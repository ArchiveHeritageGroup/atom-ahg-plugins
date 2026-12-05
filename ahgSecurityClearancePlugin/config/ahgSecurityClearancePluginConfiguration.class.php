<?php
class ahgSecurityClearancePluginConfiguration extends sfPluginConfiguration
{
    /** Shown by AtoM's stock plugin admin; omitted plugins are hidden there. */
    public static $summary = 'Security classification, user clearance and embargo enforcement';

    // Without this, sfPluginAdminPlugin's `echo $plugin::$version` is a fatal
    // Error in PHP 8 and the plugins page dies mid-render, taking the save
    // button with it. See the fuller note in ahgContactPluginConfiguration.
    public static $version = '1.0.0';

    /** Per-request guard: the MFA gate evaluates only the first dispatched action. */
    private $mfaGateChecked = false;

    public function initialize()
    {

        // Navigation entry, contributed by the plugin rather than named by the
        // theme.
        //
        // These modules were reachable only because ahgThemeB5Plugin hardcodes
        // them in its own admin menu, so on a stock AtoM install - which is what
        // the published bundles target - the plugin installed, worked, and had
        // nowhere to click from. ahgCorePlugin renders these into AtoM's own
        // quick-links menu when the theme is absent, so the entry now follows
        // the plugin and disappears with it. Issue #292.
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'securityClearance_index', [
                // A route NAME, not a module/action array. AhgNav::knownRoute()
                // is typed string, so the array raised a TypeError from inside
                // the layout - which meant every page on a themeless instance
                // returned an empty 200, not just this menu entry.
                'route' => '@security_clearances',
                'label' => 'Security clearances',
                'credentials' => ['administrator'],
                'weight' => 380,
            ]);
        }
        // Register plugin as enabled
        sfConfig::set('app_plugins_ahgSecurityClearancePlugin', true);

        // Enable modules
        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'securityClearance';
        $enabledModules[] = 'securityAudit';
        $enabledModules[] = 'accessFilter';
        $enabledModules[] = 'sso';
        sfConfig::set('sf_enabled_modules', $enabledModules);

        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);

        // #738 - session-wide per-role MFA enforcement. Fires after routing,
        // before the action runs; redirects MFA-required roles to /security/2fa
        // until they hold a valid 2FA session.
        $this->dispatcher->connect('controller.change_action', [$this, 'enforcePerRoleMfa']);

        // Classification, donor restrictions, embargo, ICIP and ODRL were shown
        // as labels but never enforced: a CONFIDENTIAL description rendered in
        // full for a logged-out visitor (tested on PSIS, 2026-10-07).
        $this->dispatcher->connect('controller.change_action', [$this, 'enforceRecordAccess']);

        // The repository page's holdings list pages through base AtoM's
        // repository/holdings JSON, straight from the search index.
        $this->dispatcher->connect('response.filter_content', [$this, 'filterHoldingsJson']);

        // Save the Security Classification and Watermark fieldsets this plugin adds
        // to base AtoM's description form; until now nothing did, and a chosen
        // classification was silently dropped. See SecurityClassificationSaveListener.
        $this->dispatcher->connect('response.filter_content', ['SecurityClassificationSaveListener', 'onResponse']);
    }

    /**
     * Drop hidden descriptions from base AtoM's repository/holdings JSON
     * (pages 2+ of the holdings list; page 1 is the theme partial). Base is
     * not touched: this filters its output. Fails closed (empty list).
     */
    public function filterHoldingsJson(sfEvent $event, $content)
    {
        try {
            $context = sfContext::getInstance();
            if ('repository' !== $context->getModuleName() || 'holdings' !== $context->getActionName()) {
                return $content;
            }
            $data = json_decode((string) $content, true);
            if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
                return $content;
            }

            $userId = $context->getUser()->getAttribute('user_id');
            $hidden = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()
                ->getRestrictedObjectIds($userId ? (int) $userId : null);
            if ([] === $hidden) {
                return $content;
            }
            $hiddenSlugs = array_flip(\Illuminate\Database\Capsule\Manager::table('slug')
                ->whereIn('object_id', $hidden)->pluck('slug')->all());

            $data['results'] = array_values(array_filter($data['results'], static function ($row) use ($hiddenSlugs) {
                $slug = basename((string) parse_url((string) ($row['url'] ?? ''), PHP_URL_PATH));

                return !isset($hiddenSlugs[$slug]);
            }));

            return json_encode($data);
        } catch (\Throwable $e) {
            error_log('holdings.filter_failed: ' . $e->getMessage());

            return json_encode(['results' => [], 'start' => 0, 'end' => 0, 'currentPage' => 1, 'lastPage' => 1]);
        }
    }

    /**
     * Refuse any page addressed by the slug of a description that
     * SearchAccessFilterService hides from this user: the view page, and
     * every other action reached through that slug (print, exports, finding
     * aids). Administrators are never refused - the service returns no ids
     * for them.
     *
     * Fails CLOSED for a slug that is a description: if the check cannot run,
     * the page is refused. Pages without a description slug are untouched.
     */
    public function enforceRecordAccess(sfEvent $event)
    {
        $params = $event->getParameters();
        $module = $params['module'] ?? '';
        // apiv2: the API signs its key holder in only inside the action, so
        // here every caller would look anonymous; ApiVisibility filters there.
        if (in_array($module, ['accessFilter', 'securityClearance', 'securityAudit', 'default', 'user', 'apiv2'], true)) {
            return;
        }

        $context = sfContext::getInstance();
        $request = $context->getRequest();

        if ('digitalobject' === $module && 'view' === ($params['action'] ?? '')) {
            $this->enforceFileAccess($context);

            return;
        }

        $slug = (string) $request->getParameter('slug', '');
        if ('' === $slug || $request->getAttribute('ahg_record_access_checked')) {
            return;
        }
        $request->setAttribute('ahg_record_access_checked', true);

        try {
            $objectId = (int) \Illuminate\Database\Capsule\Manager::table('slug as s')
                ->join('information_object as io', 'io.id', '=', 's.object_id')
                ->where('s.slug', $slug)
                ->value('io.id');
            if ($objectId <= 1) {
                return; // not a description
            }

            $userId = $context->getUser()->getAttribute('user_id');
            $hidden = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()
                ->isRestricted($objectId, $userId ? (int) $userId : null);
        } catch (\Throwable $e) {
            error_log('record.access.check_failed: ' . $e->getMessage());
            $hidden = isset($objectId) && $objectId > 1;
        }

        if (!$hidden) {
            return;
        }

        $request->setParameter('id', $objectId);
        // The title of a hidden description can itself be sensitive.
        $request->setAttribute('ahg_hide_title', true);
        // accessFilter/denied sets 403. (It answered 200 until v3.114.8: the
        // denied template threw on Symfony's escaped arrays, and the error
        // fallback sent the page as 200.)
        $context->getController()->forward('accessFilter', 'denied');

        throw new sfStopException();
    }

    /**
     * Gate the request on MFA when the signed-in user belongs to a role the
     * admin has marked MFA-required (#738). Fail-open on any error so a policy
     * misconfiguration can never take the whole site down.
     */
    public function enforcePerRoleMfa(sfEvent $event)
    {
        if ($this->mfaGateChecked) {
            return; // controller.change_action also fires on internal forwards
        }
        $this->mfaGateChecked = true;

        $params = $event->getParameters();
        $module = $params['module'] ?? '';
        $action = $params['action'] ?? '';

        // Never gate the 2FA/clearance pages themselves (loop), the login/logout
        // flow, or the error module.
        if (in_array($module, ['securityClearance', 'securityAudit', 'accessFilter', 'default'], true)) {
            return;
        }
        if ('user' === $module && in_array($action, ['login', 'logout'], true)) {
            return;
        }

        try {
            $context = sfContext::getInstance();
            $user = $context->getUser();
            if (!$user->isAuthenticated()) {
                return;
            }

            // Skip API / AJAX - a 302 would break them; the next full page load
            // catches the user.
            $request = $context->getRequest();
            $fmt = $request->getRequestFormat();
            if ($request->isXmlHttpRequest() || (null !== $fmt && 'html' !== $fmt)) {
                return;
            }

            $userId = (int) $user->getAttribute('user_id');
            if ($userId <= 0) {
                return;
            }

            require_once __DIR__ . '/../lib/Services/SecurityClearanceService.php';
            if (!SecurityClearanceService::roleRequiresMfa($userId)) {
                return;
            }
            if (SecurityClearanceService::has2FASession($userId, session_id())) {
                return;
            }

            $context->getController()->redirect('/security/2fa?return=' . urlencode($request->getUri()));

            throw new sfStopException();
        } catch (sfStopException $e) {
            throw $e; // intended redirect control-flow, not an error
        } catch (\Throwable $e) {
            error_log('mfa.gate.error: ' . $e->getMessage());
        }
    }
    
    /**
     * /uploads/r/... files are served by base AtoM's digitalobject/view, which
     * gives the public reference and thumbnail copies regardless of the
     * description's classification or embargo. Refuse the file - as a plain
     * 404, so its existence is not confirmed - when the description it belongs
     * to is hidden from this user. Fails closed.
     */
    private function enforceFileAccess(sfContext $context): void
    {
        $path = rawurldecode((string) parse_url($context->getRequest()->getUri(), PHP_URL_PATH));
        // /index.php/uploads/... reaches this action too, but the stored path has no front controller.
        $path = preg_replace('#^/[^/]+\.php(?=/)#', '', preg_replace('#/{2,}#', '/', $path));
        $slash = strrpos($path, '/');
        if (false === $slash) {
            return;
        }

        try {
            $file = \Illuminate\Database\Capsule\Manager::table('digital_object as d')
                ->leftJoin('digital_object as master', 'master.id', '=', 'd.parent_id')
                ->where('d.path', substr($path, 0, $slash + 1))
                ->where('d.name', substr($path, $slash + 1))
                ->first(['d.object_id', 'd.usage_id', 'master.object_id as master_object_id']);
            $objectId = (int) ($file->object_id ?? 0) ?: (int) ($file->master_object_id ?? 0);
            if ($objectId <= 1) {
                return; // not a description's file (or unknown - base AtoM decides)
            }

            $userId = $context->getUser()->getAttribute('user_id');
            $filter = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance();
            $hidden = $filter->isRestricted($objectId, $userId ? (int) $userId : null);

            // Embargo types that leave the record open still withhold its files;
            // staff who may update the record keep them (as EmbargoService does).
            if (!$hidden && $filter->isFileEmbargoed($objectId, (int) $file->usage_id, $userId ? (int) $userId : null)) {
                $resource = \QubitInformationObject::getById($objectId);
                $hidden = !$userId || null === $resource || !\QubitAcl::check($resource, 'update');
            }

            // Drafts: the record page refuses them without viewDraft, but their
            // reference images and thumbnails were still served.
            if (!$hidden) {
                $published = (int) \Illuminate\Database\Capsule\Manager::table('status')
                    ->where('object_id', $objectId)->where('type_id', \QubitTerm::STATUS_TYPE_PUBLICATION_ID)
                    ->value('status_id');
                if (\QubitTerm::PUBLICATION_STATUS_PUBLISHED_ID !== $published) {
                    $resource = \QubitInformationObject::getById($objectId);
                    $hidden = null === $resource || !\QubitAcl::check($resource, 'viewDraft');
                }
            }
        } catch (\Throwable $e) {
            error_log('file.access.check_failed: ' . $e->getMessage());
            $hidden = true;
        }

        if ($hidden) {
            throw new sfError404Exception('File not found');
        }
    }

    public function addRoutes(sfEvent $event)
    {
        // Single sign-on (#200). The SAML response arrives as a POST, which
        // any() does not match here, so it has its own post() route.
        $sso = new \AtomFramework\Routing\RouteLoader('sso');
        $sso->any('sso_oidc_login', '/sso/oidc/login', 'oidcLogin');
        $sso->any('sso_oidc_callback', '/sso/oidc/callback', 'oidcCallback');
        $sso->any('sso_saml_login', '/sso/saml/login', 'samlLogin');
        $sso->post('sso_saml_acs', '/sso/saml/acs', 'samlAcs');
        $sso->any('sso_saml_metadata', '/sso/saml/metadata', 'samlMetadata');
        $sso->any('sso_admin', '/admin/sso', 'admin');
        $sso->post('sso_admin_save', '/admin/sso', 'admin');
        $sso->register($event->getSubject());

        $router = new \AtomFramework\Routing\RouteLoader('securityClearance');

        // Admin clearance management routes
        $router->any('security_compliance', '/admin/security/compliance', 'securityCompliance');
        $router->any('security_clearances', '/security/clearances', 'index');
        $router->any('security_clearance_view', '/security/clearance/:id', 'view', ['id' => '\d+']);
        $router->any('security_clearance_grant', '/security/clearance/grant', 'grant');
        $router->any('security_clearance_revoke', '/security/clearance/:id/revoke', 'revoke', ['id' => '\d+']);
        $router->any('security_clearance_bulk_grant', '/security/clearance/bulk-grant', 'bulkGrant');
        $router->any('security_access_revoke', '/security/access/:id/revoke', 'revokeAccess', ['id' => '\d+']);

        // User clearance management (slug-based)
        $router->any('security_clearance_user', '/security/clearance/user/:slug', 'user', ['slug' => '[a-zA-Z0-9_-]+']);

        // Per-role MFA policy admin (#738). any() matches GET for the page;
        // POST needs its own post() route (any() 404s on POST here).
        $router->any('security_mfa_policy', '/security/2fa/policy', 'mfaPolicy');
        $router->post('security_mfa_policy_save', '/security/2fa/policy/save', 'mfaPolicy');

        // Two-Factor Authentication (TOTP)
        $router->any('security_2fa', '/security/2fa', 'twoFactor');
        $router->post('security_2fa_verify', '/security/2fa/verify', 'verifyTwoFactor');
        $router->any('security_2fa_setup', '/security/2fa/setup', 'setupTwoFactor');
        $router->post('security_2fa_confirm', '/security/2fa/confirm', 'confirmTwoFactor');
        $router->post('security_2fa_email', '/security/2fa/send-email', 'sendEmailCode');
        $router->any('security_2fa_remove', '/security/2fa/remove/:id', 'removeTwoFactor', ['id' => '\d+']);

        // WebAuthn / FIDO2 passkey MFA (#126 / #721)
        $router->any('security_webauthn_manage', '/security/2fa/webauthn', 'webauthnManage');
        $router->post('security_webauthn_register_begin', '/security/2fa/webauthn/register/begin', 'webauthnRegisterBegin');
        $router->post('security_webauthn_register_complete', '/security/2fa/webauthn/register/complete', 'webauthnRegisterComplete');
        $router->post('security_webauthn_assert_begin', '/security/2fa/webauthn/assert/begin', 'webauthnAssertBegin');
        $router->post('security_webauthn_assert_complete', '/security/2fa/webauthn/assert/complete', 'webauthnAssertComplete');
        $router->any('security_webauthn_delete', '/security/2fa/webauthn/delete/:id', 'webauthnDelete', ['id' => '\d+']);

        $router->register($event->getSubject());
    }
}
