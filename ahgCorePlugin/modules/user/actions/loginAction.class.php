<?php

/*
 * This file is part of the Access to Memory (AtoM) software.
 *
 * Access to Memory (AtoM) is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Access to Memory (AtoM) is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Access to Memory (AtoM).  If not, see <http://www.gnu.org/licenses/>.
 */

class UserLoginAction extends sfAction
{
    public function execute($request)
    {
        $this->form = new sfForm();
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        // Redirect to @homepage if the user is already authenticated
        // or the read only mode is enabled
        if (sfConfig::get('app_read_only', false) || $this->context->user->isAuthenticated()) {
            $this->redirect('@homepage');
        }

        // Redirect to the current URI in case we're forwarded to the login page
        $this->form->setDefault('next', $request->getUri());
        if ('user' == $request->module && 'login' == $request->action) {
            // Redirect to our referer otherwise
            $this->form->setDefault('next', $request->getReferer());
        }
        // A local path given on the login link (the session guard's "signed in
        // again" page) wins over the referer.
        $askedNext = (string) $request->getParameter('next');
        if ('' !== self::localPath($askedNext, $request)) {
            $this->form->setDefault('next', $askedNext);
        }

        $this->form->setValidator('next', new sfValidatorString());
        $this->form->setWidget('next', new sfWidgetFormInputHidden());

        // Use string validation if LDAP authentication's used as email not used to log in
        if ($this->context->user instanceof ldapUser) {
            $this->form->setValidator('email', new sfValidatorString(['required' => true], [
                'required' => $this->context->i18n->__('You must enter your username'),
            ]));
        } else {
            $this->form->setValidator('email', new sfValidatorEmail(['required' => true], [
                'required' => $this->context->i18n->__('You must enter your email address'),
                'invalid' => $this->context->i18n->__('This isn\'t a valid email address'),
            ]));
        }

        $this->form->setWidget('email', new sfWidgetFormInput());

        $this->form->setValidator('password', new sfValidatorString(['required' => true], [
            'required' => $this->context->i18n->__('You must enter your password'),
        ]));
        $this->form->setWidget('password', new sfWidgetFormInputPassword());

        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters());

            if ($this->form->isValid()) {
                $email = $this->form->getValue('email');
                $ip = $_SERVER['REMOTE_ADDR'] ?? '';

                // Check brute-force lockout before attempting authentication
                $lockedOut = false;
                try {
                    if (\AtomFramework\Core\Security\LoginSecurityService::isLockedOut($email, $ip)) {
                        $remaining = \AtomFramework\Core\Security\LoginSecurityService::lockoutRemaining($email);
                        $minutes = max(1, (int) ceil($remaining / 60));
                        $this->form->getErrorSchema()->addError(new sfValidatorError(
                            new sfValidatorPass(),
                            sprintf('Too many failed login attempts. Please try again in %d minute(s).', $minutes)
                        ));
                        $lockedOut = true;
                    }
                } catch (\Throwable $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Never block login due to security service errors
                }

                if (!$lockedOut) {
                    if ($this->authenticate($email, (string) $this->form->getValue('password'))) {
                        // Move a legacy (sha1 + salt) or outdated hash to Argon2id while
                        // the plaintext is at hand (catalog #243). Never blocks sign-in.
                        $this->upgradePasswordHash((string) $this->form->getValue('password'));

                        // Record successful login attempt
                        try {
                            \AtomFramework\Core\Security\LoginSecurityService::recordAttempt($email, $ip, true);
                        } catch (\Throwable $e) {
                            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                            // Don't block login
                        }

                        if (sfConfig::get('app_draft_notification_enabled') && $draftCount = QubitInformationObject::getDraftCount()) {
                            $this->getUser()->setFlash('notice', $this->getDraftNotificationText($draftCount));
                        }

                        // Can be read by reverse proxies to allow users to bypass caching
                        setcookie('atom_authenticated', '1', ['path' => '/', 'secure' => true, 'samesite' => 'strict']);

                        // SECURITY: only redirect to a path on this site (open-redirect
                        // guard). The referer arrives as a full URL, so one on this
                        // host is reduced to its path; any other host is refused.
                        $next = self::localPath((string) $this->form->getValue('next'), $request);
                        if ('' !== $next) {
                            $this->redirect($next);
                        }

                        $this->redirect('@homepage');
                    }

                    // Record failed login attempt
                    try {
                        \AtomFramework\Core\Security\LoginSecurityService::recordAttempt($email, $ip, false);
                    } catch (\Throwable $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                        // Don't block login
                    }

                    // A researcher whose registration is still pending got "unrecognized email
                    // or password" with the right password, and assumed she had mistyped. Say
                    // what is true - but only once the password is proven correct, so nothing
                    // is revealed to someone guessing.
                    $message = 'Sorry, unrecognized email or password';
                    try {
                        $row = \Illuminate\Database\Capsule\Manager::table('user')->where('email', $email)->where('active', 0)->first(['id', 'password_hash', 'salt']);
                        if ($row && class_exists('\\AtomFramework\\Core\\Security\\PasswordService')
                            && \AtomFramework\Core\Security\PasswordService::verify((string) $this->form->getValue('password'), (string) $row->password_hash, $row->salt)
                            && \Illuminate\Database\Capsule\Manager::table('research_researcher')->where('user_id', $row->id)->where('status', 'pending')->exists()) {
                            $message = 'Your researcher registration is awaiting approval. You will be emailed when it is approved.';
                        }
                    } catch (\Throwable $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    }
                    $this->form->getErrorSchema()->addError(new sfValidatorError(new sfValidatorPass(), $message));
                }
            }

            // In some templates (language menu for example) the links are generated
            // with all the request params (including POST) which appends the password
            // and email to them when the login does not succeed.
            unset($request['email'], $request['password']);
        }
    }

    private function getDraftNotificationText($draftCount)
    {
        $draftUrl = $this->context->routing->generate(null, [
            'module' => 'search',
            'action' => 'descriptionUpdates',
            'limit' => 10,
            'sort' => 'updatedDown',
            'className' => 'QubitInformationObject',
            'dateOf' => 'CREATED_AT',
            // The count covers every draft, but the page defaults to the last month,
            // so older drafts were counted and then not shown (RARI, 29 Oct 2026).
            'startDate' => '1970-01-01',
            'publicationStatus' => QubitTerm::PUBLICATION_STATUS_DRAFT_ID,
        ]);

        return $this->context->i18n->__('%1% draft(s) available (visit %2%newest additions%3% page to browse them)', ['%1%' => $draftCount, '%2%' => '<a class="alert-link" href="'.$draftUrl.'">', '%3%' => '</a>']);
    }

    /**
     * The path to return to after signing in, or '' when there is none: a local
     * path as given, or the path of a full URL on this same host. Another host,
     * a scheme-relative //host, and the login page itself (a loop) give ''.
     */
    public static function localPath(string $next, sfWebRequest $request): string
    {
        if (preg_match('#^https?://#i', $next)) {
            $parts = parse_url($next);
            $host = explode(':', (string) $request->getHost())[0];
            if (!$parts || 0 !== strcasecmp($parts['host'] ?? '', $host)) {
                return '';
            }
            $next = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        }
        if (!preg_match('#^/(?!/)#', $next) || preg_match('#^/(index\.php/)?user/login\b#', $next)) {
            return '';
        }

        return $next;
    }

    /**
     * Rehash the signed-in user's password with the framework's current scheme
     * when PasswordService says it needs it. Base AtoM only verifies (QubitUser,
     * locked), so legacy hashes were never upgraded. LDAP accounts hold no local
     * password and are skipped.
     *
     * Only where base verifies through PasswordService: stock base QubitUser checks
     * password_verify(sha1(salt.plaintext)) and cannot read an Argon2id hash, so on
     * RARI and Archaeology every user could sign in once and was then locked out
     * (28 Oct 2026).
     */
    private function upgradePasswordHash(string $plaintext): void
    {
        if ('' === $plaintext || $this->context->user instanceof ldapUser
            || !class_exists('\\AtomFramework\\Core\\Security\\PasswordService')
            || !self::baseVerifiesNewScheme()) {
            return;
        }

        try {
            $userId = (int) $this->context->user->getUserID();
            $row = \Illuminate\Database\Capsule\Manager::table('user')->where('id', $userId)->first(['password_hash', 'salt']);
            if ($row && \AtomFramework\Core\Security\PasswordService::needsUpgrade((string) $row->password_hash, $row->salt)) {
                \Illuminate\Database\Capsule\Manager::table('user')->where('id', $userId)
                    ->update(\AtomFramework\Core\Security\PasswordService::hash($plaintext));
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }
    }

    /**
     * Sign in with a local AtoM account, checking the password here rather than
     * in base QubitUser::checkCredentials.
     *
     * Base verifies only the legacy sha1(salt.plaintext) hash. Where base still
     * carries the old QubitUser patch (PSIS), upgradePasswordHash() has moved
     * signed-in users to Argon2id, so after any base upgrade (AtoM 2.11) every
     * one of them would be locked out. Same rules as base: account found by
     * email, active, password valid, then myUser::signIn().
     *
     * LDAP, CAS and OIDC sites use their own user class and authenticate(), so
     * they keep it; so does a site without the framework's PasswordService.
     * Base's basic-auth sign-in (DIP upload) still goes through base.
     */
    private function authenticate(string $email, string $password): bool
    {
        $user = $this->context->user;
        if ('myUser' !== get_class($user) || !class_exists('\\AtomFramework\\Core\\Security\\PasswordService')) {
            return $user->authenticate($email, $password);
        }
        if ('anonymous' === $email || '' === $password) {
            return false;
        }

        $criteria = new Criteria();
        $criteria->add(QubitUser::EMAIL, $email);
        $account = QubitUser::getOne($criteria);
        if (null === $account || !$account->active
            || !\AtomFramework\Core\Security\PasswordService::verify($password, (string) $account->getPasswordHash(), $account->getSalt())) {
            return false;
        }

        $user->signIn($account);

        return true;
    }

    /**
     * Whether base QubitUser::checkCredentials verifies through PasswordService.
     * ponytail: reads the method's source; if base ever moves the check elsewhere
     * this says no and hashes simply stay legacy, which still signs in.
     */
    private static function baseVerifiesNewScheme(): bool
    {
        try {
            $m = new \ReflectionMethod('QubitUser', 'checkCredentials');
            $lines = file((string) $m->getFileName());
            $body = implode('', array_slice($lines, $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));

            return false !== strpos($body, 'PasswordService::verify');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
