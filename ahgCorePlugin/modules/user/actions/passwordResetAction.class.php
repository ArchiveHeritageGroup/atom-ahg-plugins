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

                // Find user by email
                if (class_exists('Criteria')) {
                    $criteria = new Criteria();
                    $criteria->add(QubitUser::EMAIL, $email);
                    $user = QubitUser::getOne($criteria);
                } else {
                    $row = DB::table('user')->where('email', $email)->first();
                    $user = $row ? QubitUser::getById($row->id) : null;
                }

                if ($user) {
                    // Generate reset token
                    $token = bin2hex(random_bytes(32));
                    $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));

                    // Store token via WriteService. A token that could not be stored
                    // must not be emailed: the link would only ever fail.
                    try {
                        WriteServiceFactory::user()->savePasswordResetToken(
                            (int) $user->id,
                            $token,
                            $expiry
                        );
                        $stored = true;
                    } catch (\Throwable $e) {
                        error_log('passwordReset: could not store reset token: '.$e->getMessage());
                        $stored = false;
                    }

                    // Tell the user what actually happened.
                    //
                    // The send used to be fire-and-forget, with the success
                    // message printed unconditionally on the next line. With SMTP
                    // disabled - which is the shipped default, smtp_enabled 0 and
                    // no host - the token was stored, nothing was sent, and the
                    // user was told to go and check their inbox. Nothing appeared
                    // in the log either.
                    if (!$stored) {
                        $this->getUser()->setFlash('error', $this->context->i18n->__('The reset message could not be sent. Please contact an administrator.'));
                    } elseif ('1' !== (string) $this->getEmailSetting('smtp_enabled', '0')) {
                        $this->getUser()->setFlash('error', $this->context->i18n->__('Email is not configured on this site, so the reset message could not be sent. Please contact an administrator.'));
                    } elseif ($this->sendResetEmail($user, $token)) {
                        $this->getUser()->setFlash('notice', $this->context->i18n->__('Password reset instructions have been sent to your email.'));
                    } else {
                        $this->getUser()->setFlash('error', $this->context->i18n->__('The reset message could not be sent. Please contact an administrator.'));
                    }
                } else {
                    // Don't reveal if email exists (security best practice)
                    $this->getUser()->setFlash('notice', $this->context->i18n->__('If that email exists, reset instructions have been sent.'));
                }

                $this->redirect(['module' => 'user', 'action' => 'login']);
            }
        } else {
            // Bind defaults for GET request
            $this->form->bind($defaults);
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
