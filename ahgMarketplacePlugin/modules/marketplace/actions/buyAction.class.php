<?php

use AtomFramework\Http\Controllers\AhgController;

require_once dirname(__FILE__, 4).'/lib/Services/TransactionService.php';
require_once dirname(__FILE__, 4).'/lib/Services/MarketplaceService.php';

use AtomAhgPlugins\ahgMarketplacePlugin\Services\TransactionService;
use AtomAhgPlugins\ahgMarketplacePlugin\Services\MarketplaceService;
use Illuminate\Database\Capsule\Manager as DB;

class marketplaceBuyAction extends AhgController
{
    public function execute($request)
    {
        if (!$this->context->user->isAuthenticated()) {
            $this->getUser()->setFlash('error', 'Please log in to continue.');
            $this->redirect(['module' => 'user', 'action' => 'login']);
        }

        $userId = (int) $this->context->user->getAttribute('user_id');
        $slug = $request->getParameter('slug');

        if (empty($slug)) {
            $this->redirect(['module' => 'marketplace', 'action' => 'browse']);
        }

        // Get listing
        $listing = DB::table('marketplace_listing')->where('slug', $slug)->first();
        if (!$listing) {
            $this->forward404();
        }

        // Validate listing is active
        if ($listing->status !== 'active') {
            $this->getUser()->setFlash('error', 'This listing is no longer available.');
            $this->redirect(['module' => 'marketplace', 'action' => 'listing', 'slug' => $slug]);
        }

        // Validate fixed price type (or auction buy-now)
        if ($listing->listing_type === 'offer_only') {
            $this->getUser()->setFlash('error', 'This listing only accepts offers.');
            $this->redirect(['module' => 'marketplace', 'action' => 'offerForm', 'slug' => $slug]);
        }

        $transactionService = new TransactionService();

        if ($listing->listing_type === 'auction') {
            // Handle auction buy-now
            $auction = DB::table('marketplace_auction')
                ->where('listing_id', $listing->id)
                ->first();

            if (!$auction || !$auction->buy_now_price) {
                $this->getUser()->setFlash('error', 'Buy Now is not available for this auction.');
                $this->redirect(['module' => 'marketplace', 'action' => 'listing', 'slug' => $slug]);
            }

            require_once dirname(__FILE__, 4).'/lib/Services/AuctionService.php';
            $auctionService = new \AtomAhgPlugins\ahgMarketplacePlugin\Services\AuctionService();
            $buyResult = $auctionService->buyNow($auction->id, $userId);

            if (!$buyResult['success']) {
                $this->getUser()->setFlash('error', $buyResult['error']);
                $this->redirect(['module' => 'marketplace', 'action' => 'listing', 'slug' => $slug]);
            }

            // Create transaction from auction
            $result = $transactionService->createFromAuction($auction->id);
        } else {
            // Fixed price purchase
            $result = $transactionService->createFromFixedPrice($listing->id, $userId);
        }

        if (!$result['success']) {
            $this->getUser()->setFlash('error', $result['error']);
            $this->redirect(['module' => 'marketplace', 'action' => 'listing', 'slug' => $slug]);
        }

        // Payment is handled from My Purchases. (The cart has no place for marketplace items.)
        $this->getUser()->setFlash('notice', 'Purchase initiated. Transaction #' . ($result['transaction']->transaction_number ?? $result['transaction_id']) . ' created.');
        $this->redirect(['module' => 'marketplace', 'action' => 'myPurchases']);
    }
}
