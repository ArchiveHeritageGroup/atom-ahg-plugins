<?php

namespace AtomAhgPlugins\ahgCartPlugin\Services;

require_once dirname(__DIR__) . '/Repositories/EcommerceRepository.php';
require_once dirname(__DIR__) . '/Repositories/CartRepository.php';
require_once __DIR__ . '/CartService.php';

use AtomAhgPlugins\ahgCartPlugin\Repositories\EcommerceRepository;
use AtomAhgPlugins\ahgCartPlugin\Repositories\CartRepository;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * E-Commerce Service - Business logic for orders, payments, checkout
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class EcommerceService
{
    private EcommerceRepository $ecommerceRepo;
    private CartRepository $cartRepo;

    public function __construct()
    {
        $this->ecommerceRepo = new EcommerceRepository();
        $this->cartRepo = new CartRepository();
    }

    // ========================================================================
    // MODE DETECTION
    // ========================================================================

    /**
     * Check if e-commerce is enabled for a repository
     */
    public function isEcommerceEnabled(?int $repositoryId = null): bool
    {
        return $this->ecommerceRepo->isEcommerceEnabled($repositoryId);
    }

    /**
     * Get e-commerce settings
     */
    public function getSettings(?int $repositoryId = null): ?object
    {
        return $this->ecommerceRepo->getSettings($repositoryId);
    }

    // ========================================================================
    // CART WITH PRICING
    // ========================================================================

    /**
     * Get cart items with pricing information
     */
    public function getCartWithPricing($userId = null, ?int $repositoryId = null, $sessionId = null): array
    {
        $items = CartService::visibleOnly($this->cartRepo->getCart($userId, $sessionId)); // #252
        $result = [];
        $settings = $this->getSettings($repositoryId);
        $vatRate = $settings->vat_rate ?? 15.00;

        foreach ($items as $item) {
            $title = DB::table('information_object_i18n')
                ->where('id', $item->archival_description_id)
                ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->value('title');

            $slug = DB::table('slug')
                ->where('object_id', $item->archival_description_id)
                ->value('slug');

            $hasDigitalObject = DB::table('digital_object')
                ->where('object_id', $item->archival_description_id)
                ->exists();

            // Get pricing if product_type_id is set
            $pricing = null;
            if ($item->product_type_id) {
                $pricing = $this->ecommerceRepo->getPrice($item->product_type_id, $repositoryId);
            }

            $unitPrice = $item->unit_price ?? ($pricing->price ?? 0);
            $quantity = $item->quantity ?? 1;
            $lineTotal = $unitPrice * $quantity;

            $result[] = (object) [
                'id' => $item->id,
                'user_id' => $item->user_id,
                'archival_description_id' => $item->archival_description_id,
                'title' => $title ?? $item->archival_description ?? 'Untitled',
                'slug' => $slug ?? $item->slug,
                'has_digital_object' => $hasDigitalObject,
                'product_type_id' => $item->product_type_id,
                'product_name' => $pricing->name ?? null,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'notes' => $item->notes,
                'created_at' => $item->created_at,
            ];
        }

        return $result;
    }

    /**
     * Calculate cart totals
     */
    public function calculateCartTotals(array $items, ?int $repositoryId = null): array
    {
        $settings = $this->getSettings($repositoryId);
        $vatRate = $settings->vat_rate ?? 15.00;
        $priceIncludesVat = true; // Default assumption

        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += $item->line_total;
        }

        // Calculate VAT
        if ($priceIncludesVat) {
            // VAT is included in prices, extract it
            $vatAmount = $subtotal - ($subtotal / (1 + ($vatRate / 100)));
            $netAmount = $subtotal - $vatAmount;
        } else {
            // VAT not included, add it
            $netAmount = $subtotal;
            $vatAmount = $subtotal * ($vatRate / 100);
            $subtotal = $netAmount + $vatAmount;
        }

        return [
            'item_count' => count($items),
            'net_amount' => round($netAmount, 2),
            'vat_rate' => $vatRate,
            'vat_amount' => round($vatAmount, 2),
            'subtotal' => round($subtotal, 2),
            'total' => round($subtotal, 2),
            'currency' => $settings->currency ?? 'ZAR',
        ];
    }

    /**
     * Update cart item with product selection
     */
    public function updateCartItemProduct(int $cartId, int $productTypeId, ?int $repositoryId = null): array
    {
        $pricing = $this->ecommerceRepo->getPrice($productTypeId, $repositoryId);
        
        if (!$pricing) {
            return ['success' => false, 'message' => 'Product not found.'];
        }

        DB::table('cart')
            ->where('id', $cartId)
            ->update([
                'product_type_id' => $productTypeId,
                'unit_price' => $pricing->price,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        return ['success' => true, 'message' => 'Product updated.', 'price' => $pricing->price];
    }

    // ========================================================================
    // CHECKOUT & ORDER CREATION
    // ========================================================================

    /**
     * Create order from cart (E-Commerce mode)
     */
    public function createOrderFromCart(?int $userId, array $customerData, ?string $sessionId = null, ?int $repositoryId = null): array
    {
        $items = $this->getCartWithPricing($userId, $repositoryId, $sessionId);
        
        if (empty($items)) {
            return ['success' => false, 'message' => 'Cart is empty.'];
        }

        $totals = $this->calculateCartTotals($items, $repositoryId);

        // Create order
        $orderId = $this->ecommerceRepo->createOrder([
            'user_id' => $userId,
            'session_id' => $sessionId,
            'repository_id' => $repositoryId,
            'status' => 'pending',
            'subtotal' => $totals['net_amount'],
            'vat_amount' => $totals['vat_amount'],
            'total' => $totals['total'],
            'currency' => $totals['currency'],
            'customer_name' => $customerData['name'] ?? null,
            'customer_email' => $customerData['email'] ?? null,
            'customer_phone' => $customerData['phone'] ?? null,
            'billing_address' => $customerData['billing_address'] ?? null,
            'shipping_address' => $customerData['shipping_address'] ?? null,
            'notes' => $customerData['notes'] ?? null,
        ]);

        // Add order items
        foreach ($items as $item) {
            $this->ecommerceRepo->addOrderItem([
                'order_id' => $orderId,
                'archival_description_id' => $item->archival_description_id,
                'archival_description' => $item->title,
                'slug' => $item->slug,
                'product_type_id' => $item->product_type_id,
                'product_name' => $item->product_name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
            ]);
        }

        // Clear cart
        $this->cartRepo->clearByUserId($userId);

        $order = $this->ecommerceRepo->getOrder($orderId);

        return [
            'success' => true,
            'message' => 'Order created successfully.',
            'order_id' => $orderId,
            'order_number' => $order->order_number,
            'total' => $totals['total'],
        ];
    }

    // ========================================================================
    // PAYMENT PROCESSING
    // ========================================================================

    /**
     * Initiate PayFast payment
     */
    public function initiatePayFastPayment(int $orderId): array
    {
        $order = $this->ecommerceRepo->getOrder($orderId);
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found.'];
        }

        $settings = $this->getSettings($order->repository_id);
        if (!$settings || !$settings->payfast_merchant_id) {
            return ['success' => false, 'message' => 'PayFast not configured.'];
        }

        $sandbox = $settings->payfast_sandbox ?? true;
        $baseUrl = $sandbox 
            ? 'https://sandbox.payfast.co.za/eng/process'
            : 'https://www.payfast.co.za/eng/process';

        // Get site URL
        $siteUrl = \sfConfig::get('app_siteBaseUrl', 'https://psis.theahg.co.za');
        
        // Parse customer name
        $nameParts = explode(' ', trim($order->customer_name ?? ''));
        $firstName = $nameParts[0] ?? '';
        $lastName = count($nameParts) > 1 ? implode(' ', array_slice($nameParts, 1)) : '';

        // Build PayFast data array - ORDER MATTERS for signature!
        $pfData = [
            'merchant_id' => trim($settings->payfast_merchant_id),
            'merchant_key' => trim($settings->payfast_merchant_key),
            'return_url' => $siteUrl . '/index.php/cart/order/' . $order->order_number,
            'cancel_url' => $siteUrl . '/index.php/cart',
            'notify_url' => $siteUrl . '/index.php/cart/payment/notify',
        ];
        
        // Add optional buyer details
        if (!empty($firstName)) {
            $pfData['name_first'] = substr($firstName, 0, 100);
        }
        if (!empty($lastName)) {
            $pfData['name_last'] = substr($lastName, 0, 100);
        }
        if (!empty($order->customer_email)) {
            $pfData['email_address'] = trim($order->customer_email);
        }
        
        // Transaction details
        $pfData['m_payment_id'] = $order->order_number;
        $pfData['amount'] = number_format((float)$order->total, 2, '.', '');
        $pfData['item_name'] = 'Order-' . $order->order_number;

        // Generate signature string - do NOT urlencode for signature calculation
        $signatureString = '';
        foreach ($pfData as $key => $val) {
            if ($val !== null && $val !== '') {
                $signatureString .= $key . '=' . urlencode(trim($val)) . '&';
            }
        }
        // Remove trailing &
        $signatureString = rtrim($signatureString, '&');
        
        // Add passphrase if set (for sandbox, leave empty)
        $passphrase = trim($settings->payfast_passphrase ?? '');
        if (!empty($passphrase)) {
            $signatureString .= '&passphrase=' . urlencode($passphrase);
        }
        
        // Generate MD5 signature
        $pfData['signature'] = md5($signatureString);

        // Create payment record (use configured gateway)
        $gateway = $settings->payment_gateway ?? 'payfast';
        $this->ecommerceRepo->createPayment([
            'order_id' => $orderId,
            'payment_gateway' => $gateway,
            'amount' => $order->total,
            'currency' => $order->currency,
            'status' => 'pending',
        ]);

        return [
            'success' => true,
            'payment_url' => $baseUrl,
            'payment_data' => $pfData,
            'method' => 'POST',
        ];
    }

    /**
     * Process PayFast ITN (Instant Transaction Notification)
     */
    public function processPayFastNotification(array $data): array
    {
        $orderNumber = $data['m_payment_id'] ?? null;
        if (!$orderNumber) {
            return ['success' => false, 'message' => 'Invalid notification.'];
        }

        $order = $this->ecommerceRepo->getOrderByNumber($orderNumber);
        if (!$order) {
            return ['success' => false, 'message' => 'Order not found.'];
        }

        // #180: validate the PayFast ITN before trusting payment_status. Without
        // this, anyone could POST payment_status=COMPLETE to mark any order paid
        // and trigger download-token generation. Validation = signature + amount
        // + PayFast server validate-callback (source IP advisory).
        $settings = $this->getSettings($order->repository_id ?? null);
        if (!$this->validatePayFastItn($data, $order, $settings)) {
            error_log('[ahgCart] PayFast ITN REJECTED for order ' . $orderNumber);

            return ['success' => false, 'message' => 'ITN validation failed.'];
        }

        $paymentStatus = $data['payment_status'] ?? '';
        $transactionId = $data['pf_payment_id'] ?? null;

        if ($paymentStatus === 'COMPLETE') {
            // Update order
            $this->ecommerceRepo->updateOrderStatus($order->id, 'paid');

            // Update payment
            DB::table('ahg_payment')
                ->where('order_id', $order->id)
                ->where('payment_gateway', 'payfast')
                ->update([
                    'status' => 'completed',
                    'transaction_id' => $transactionId,
                    'gateway_response' => json_encode($data),
                    'paid_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            // Generate download tokens for digital items
            $this->generateDownloadTokens($order->id);

            // Send admin notification email if configured
            $this->notifyAdmin($order, $transactionId);

            return ['success' => true, 'message' => 'Payment processed.'];
        }

        return ['success' => false, 'message' => 'Payment not completed.'];
    }

    /**
     * Validate a PayFast ITN (#180). Returns true only when the notification is
     * provably from PayFast for this order. Any failure => reject (the order is
     * NOT marked paid; PayFast will retry, so we fail closed).
     */
    private function validatePayFastItn(array $data, object $order, ?object $settings): bool
    {
        $passphrase = $settings ? trim((string) ($settings->payfast_passphrase ?? '')) : '';

        // 1. Signature (strong when a passphrase is configured).
        if (!$this->verifyPayFastSignature($data, $passphrase)) {
            error_log('[ahgCart] ITN signature mismatch');

            return false;
        }

        // 2. Amount must match the order total (cent tolerance).
        if (isset($data['amount_gross']) && isset($order->total)) {
            if (abs((float) $order->total - (float) $data['amount_gross']) > 0.01) {
                error_log('[ahgCart] ITN amount mismatch');

                return false;
            }
        }

        // 3. Source IP - advisory only (reverse proxies can rewrite REMOTE_ADDR);
        // logged but not fatal, the server validate-callback is the hard check.
        if (!$this->payFastSourceIpValid()) {
            error_log('[ahgCart] ITN source IP not in PayFast ranges (advisory)');
        }

        // 4. Server-to-server validate-callback - the authoritative check: ask
        // PayFast whether it really sent this. No false positives.
        $sandbox = $settings ? (bool) ($settings->payfast_sandbox ?? true) : true;
        if (!$this->payFastServerConfirm($data, $sandbox)) {
            error_log('[ahgCart] ITN server validate-callback failed');

            return false;
        }

        return true;
    }

    private function verifyPayFastSignature(array $data, string $passphrase): bool
    {
        if (empty($data['signature'])) {
            return false;
        }
        $str = '';
        foreach ($data as $key => $val) {
            if ($key === 'signature') {
                continue;
            }
            $str .= $key . '=' . urlencode(trim((string) $val)) . '&';
        }
        $str = rtrim($str, '&');
        if ($passphrase !== '') {
            $str .= '&passphrase=' . urlencode($passphrase);
        }

        return hash_equals(md5($str), strtolower((string) $data['signature']));
    }

    private function payFastSourceIpValid(): bool
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($remote === '') {
            return false;
        }
        $valid = [];
        foreach (['www.payfast.co.za', 'sandbox.payfast.co.za', 'w1w.payfast.co.za', 'w2w.payfast.co.za'] as $h) {
            $ips = gethostbynamel($h);
            if ($ips) {
                $valid = array_merge($valid, $ips);
            }
        }

        return in_array($remote, $valid, true);
    }

    private function payFastServerConfirm(array $data, bool $sandbox): bool
    {
        $url = $sandbox
            ? 'https://sandbox.payfast.co.za/eng/query/validate'
            : 'https://www.payfast.co.za/eng/query/validate';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($data),
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        if (!is_string($resp)) {
            return false;
        }
        $lines = explode("\n", trim($resp));

        return strtoupper(trim($lines[0])) === 'VALID';
    }

    /**
     * Deny-by-default order ownership check (#180). The viewer owns the order
     * ONLY when: they are an admin; OR an authenticated user whose id equals the
     * order's user_id; OR an anonymous visitor whose session matches the order's
     * (non-empty) session_id. A NULL user_id/session_id never passes - closing
     * the prior null-conditional bypass that leaked guest orders to any user and
     * account orders to any anon.
     */
    public function viewerOwnsOrder(object $order, ?int $userId, bool $isAdmin, ?string $sessionId): bool
    {
        if ($isAdmin) {
            return true;
        }
        if ($userId) {
            return (int) ($order->user_id ?? 0) === (int) $userId;
        }

        return !empty($order->session_id)
            && !empty($sessionId)
            && hash_equals((string) $order->session_id, (string) $sessionId);
    }

    /**
     * Generate download tokens for paid order
     */
    public function generateDownloadTokens(int $orderId): array
    {
        $items = $this->ecommerceRepo->getOrderItems($orderId);
        $tokens = [];

        foreach ($items as $item) {
            $productType = $this->ecommerceRepo->getProductType($item->product_type_id);
            
            if ($productType && $productType->is_digital) {
                $token = $this->ecommerceRepo->createDownloadToken($item->id);
                $tokens[$item->id] = $token;

                // Update order item with download URL
                DB::table('ahg_order_item')
                    ->where('id', $item->id)
                    ->update([
                        'download_url' => '/cart/download/' . $token,
                        'download_expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
                    ]);
            }
        }

        return $tokens;
    }

    // ========================================================================
    // ORDER MANAGEMENT
    // ========================================================================

    public function getOrder(int $orderId): ?object
    {
        return $this->ecommerceRepo->getOrder($orderId);
    }

    public function getOrderByNumber(string $orderNumber): ?object
    {
        return $this->ecommerceRepo->getOrderByNumber($orderNumber);
    }

    public function getUserOrders(int $userId): array
    {
        return $this->ecommerceRepo->getUserOrders($userId);
    }

    public function getOrderItems(int $orderId): array
    {
        return $this->ecommerceRepo->getOrderItems($orderId);
    }

    public function getProductTypes(): array
    {
        return $this->ecommerceRepo->getProductTypes();
    }

    public function getPricing(?int $repositoryId = null): array
    {
        return $this->ecommerceRepo->getPricing($repositoryId);
    }

    public function getAllPricing(?int $repositoryId = null): array
    {
        return $this->ecommerceRepo->getPricing($repositoryId);
    }

    /**
     * Send admin notification email when an order is paid.
     */
    protected function notifyAdmin(object $order, ?string $transactionId): void
    {
        try {
            $settings = $this->getSettings($order->repository_id);
            $email = $settings->admin_notification_email ?? null;

            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $subject = '[AtoM Heratio] Order paid: ' . $order->order_number;
            $body = sprintf(
                "Order %s has been paid.\n\nCustomer: %s (%s)\nTotal: %s %s\nTransaction: %s\nTime: %s\n",
                $order->order_number,
                $order->customer_name ?? 'N/A',
                $order->customer_email ?? 'N/A',
                $order->currency,
                number_format((float) $order->total, 2),
                $transactionId ?? 'N/A',
                date('Y-m-d H:i:s')
            );

            \AhgCore\Services\EmailService::send($email, $subject, $body, ['log_as' => 'Order paid notice']);
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Notification is best-effort
        }
    }
}