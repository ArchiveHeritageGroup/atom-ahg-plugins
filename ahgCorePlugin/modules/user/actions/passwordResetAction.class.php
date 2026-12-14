<?php
use AtomFramework\Http\Controllers\AhgController;
use AtomFramework\Services\Write\WriteServiceFactory;
use Illuminate\Database\Capsule\Manager as DB;

class UserPasswordResetAction extends AhgController
{
    public static $NAMES = [
        'email',
    ];

    public function execute($request)
    {
        $this->form = new sfForm([], [], false);
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        foreach ($this::$NAMES as $name) {
            $this->addField($name);
        }

        // Handle CSRF token
        $csrfToken = $this->form->getCSRFToken();
        if ('' == $csrfToken) {
            $csrfToken = bin2hex(random_bytes(16));
        }

        $defaults = [
            '_csrf_token' => $csrfToken,
        ];

        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters() + $defaults);

            if ($this->form->isValid()) {
                $email = $this->form->getValue('email');

                // The answer says nothing about the address. Whether an account exists,
                // and whether its email went out, goes to the log and not to whoever asks.
                // What the whole site cannot do is said to everybody.
                if (!$this->canReset()) {
                    $this->getUser()->setFlash('error', $this->context->i18n->__('This site cannot send reset emails at the moment. Please contact an administrator.'));
                    $this->redirect(['module' => 'user', 'action' => 'login']);
                }

                // After the page has gone out: sending takes a second or more, and a
                // slower answer would give the account away just as well.
                register_shutdown_function(function () use ($email) {
                    try {
                        if (function_exists('fastcgi_finish_request')) {
                            session_write_close();
                            fastcgi_finish_request();
                        }
                        $this->resetFor($email);
                    } catch (\Throwable $e) {
                        $this->logFailure('Password reset failed: '.$e->getMessage());
                    }
                });

                $this->getUser()->setFlash('notice', $this->context->i18n->__('If that address has an account, a reset link is on its way. It works for one hour. If nothing arrives, please contact an administrator.'));
                $this->redirect(['module' => 'user', 'action' => 'login']);
            }
        } else {
            // Bind defaults for GET request
            $this->form->bind($defaults);
        }
    }

    /** Email is on and there is a table to keep the link in. */
    protected function canReset(): bool
    {
        try {
            return '1' === (string) $this->getEmailSetting('smtp_enabled', '0')
                && \AhgCore\Core\AhgDb::hasOptionalTable('ahg_password_reset');
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected function resetFor(string $email): void
    {
        $row = DB::table('user')->where('email', $email)->first();
        if (!$row) {
            return;
        }

        // Stored first: a link that was not stored would only ever fail.
        $token = bin2hex(random_bytes(32));
        WriteServiceFactory::user()->savePasswordResetToken((int) $row->id, $token, date('Y-m-d H:i:s', strtotime('+1 hour')));

        if (!$this->sendResetEmail($row, $token)) {
            $this->logFailure('A password reset email could not be sent. Send a test email from AHG Settings > Email to see why.');
        }
    }

    /**
     * To the error log in AHG Settings. Once the page has gone out, PHP drops
     * error_log() on a server without a PHP log file of its own.
     */
    private function logFailure(string $message): void
    {
        error_log($message);
        if (class_exists(\AhgCore\Services\ErrorNotificationService::class)) {
            \AhgCore\Services\ErrorNotificationService::logToDatabase('error', $message, __FILE__, null, null, null);
        }
    }

    protected function addField($name)
    {
        switch ($name) {
            case 'email':
                $this->form->setDefault('email', '');
                $this->form->setValidator('email', new sfValidatorEmail(['required' => true]));
                $this->form->setWidget('email', new sfWidgetFormInput());
                break;
        }
    }

    /**
     * Get email setting from email_setting table
     */
    protected function getEmailSetting(string $key, $default = null)
    {
        // Bootstrap Laravel DB
        \AhgCore\Core\AhgDb::init();
        
        $setting = DB::table('email_setting')
            ->where('setting_key', $key)
            ->first();
        
        return $setting ? $setting->setting_value : $default;
    }

    /**
     * @return bool whether the message was actually handed to the mail server
     */
    protected function sendResetEmail($user, $token): bool
    {
        try {
            // Generate reset URL
            $resetUrl = $this->getController()->genUrl([
                'module' => 'user',
                'action' => 'passwordResetConfirm',
                'token' => $token
            ], true);

            // Build email body
            $body = "Hello,\n\n";
            $body .= "You requested a password reset for your account.\n\n";
            $body .= "Click the following link to reset your password:\n";
            $body .= $resetUrl . "\n\n";
            $body .= "This link will expire in 1 hour.\n\n";
            $body .= "If you did not request this reset, please ignore this email.\n\n";
            $body .= "Username: " . $user->username . "\n";

            // Through the shared email code: it decrypts the stored mail password.
            // This page used to read the setting itself and sign in with the
            // encrypted text, so every reset failed where the password is encrypted.
            // Never queued: a waiting email would keep the reset link in plain text.
            if (!class_exists(\AhgCore\Services\EmailService::class)) {
                require_once dirname(__DIR__, 3).'/lib/Services/EmailService.php';
            }

            return \AhgCore\Services\EmailService::send($user->email, 'Password Reset Request', $body, ['no_queue' => true]);
        } catch (\Throwable $e) {
            error_log('Password reset email could not be sent: '.$e->getMessage());

            return false;
        }
    }
}
