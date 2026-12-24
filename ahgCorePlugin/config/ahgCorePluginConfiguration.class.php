<?php

/**
 * ahgCorePlugin Configuration
 *
 * Core utilities plugin for AHG extensions.
 * Provides shared services and contracts for all AHG plugins.
 */
class ahgCorePluginConfiguration extends sfPluginConfiguration
{
    /**
     * Shown by AtoM's stock plugin admin (sfPluginAdminPlugin). A plugin without
     * $summary is silently omitted from that list - see
     * plugins/sfPluginAdminPlugin/modules/sfPluginAdminPlugin/actions/pluginsAction.class.php:59.
     * Must not contain the word "theme", which the same line uses to filter themes out.
     */
    public static $summary = 'Core utilities and shared services for AHG plugins';

    public static $version = '1.0.0';

    /**
     * Plugin initialization
     */
    public function initialize()
    {
        // Bring the framework up before anything else in this plugin or any
        // other AHG plugin runs. See bootstrapFramework() for why this lives
        // here rather than in AtoM's ProjectConfiguration.
        self::bootstrapFramework($this->configuration->getRootDir());

        // Session cookie SameSite (audit, Dec 2026): it had none. Lax keeps the
        // cookie off cross-site POSTs and sub-requests. Set before the session
        // starts. A site whose single sign-on posts back from another site and
        // needs the session then can set app_session_cookie_samesite: None (with HTTPS).
        if (PHP_SAPI !== 'cli' && PHP_SESSION_NONE === session_status()) {
            $sameSite = (string) sfConfig::get('app_session_cookie_samesite', 'Lax');
            if (in_array($sameSite, ['Lax', 'Strict', 'None'], true)) {
                ini_set('session.cookie_samesite', $sameSite);
            }
        }

        // Register autoloader for AhgCore namespace
        $this->registerAutoloader();

        // Uploaded XML may not pull in other files or addresses (XXE). See XmlEntityGuard.
        \AhgCore\Listeners\XmlEntityGuard::register($this->configuration->getRootDir());

        // Register global error notification handler
        \AhgCore\Services\ErrorNotificationService::register();

        // Register queue handler for async error alert emails
        if (class_exists('AtomFramework\Services\QueueJobRegistry', false)) {
            \AtomFramework\Services\QueueJobRegistry::register(
                'error:send-alert',
                'AhgCore\Services\ErrorAlertQueueHandler'
            );
        }

        // Culture guard (HTTP 500 fix): reset any request culture that is not an
        // enabled UI language (app_i18n_languages) back to the default culture.
        // Without this, term/actor/IO browse sorts on i18n.<culture>.title.alphasort,
        // which has no mapping in OpenSearch for non-enabled cultures present only in
        // (test/legacy) i18n data - crawlers follow the translation-link switcher to
        // those cultures and every page 500s. Falling back to the default renders the
        // page normally instead of erroring.
        $this->dispatcher->connect('controller.change_action', ['ahgCorePluginConfiguration', 'enforceEnabledCulture']);

        // Missing-representation guard. Connected after enforceEnabledCulture so
        // that guard's HTML fallback for authority modules is applied first.
        $this->dispatcher->connect('controller.change_action', ['ahgCorePluginConfiguration', 'refuseUnavailableFormat']);

        // default/fullTreeView is only a base class for the tree actions; it has no
        // template, so opening it directly was a 500.
        $this->dispatcher->connect('controller.change_action', ['ahgCorePluginConfiguration', 'refuseDirectFullTreeView']);

        // Cross-site POST guard for every action, not only AhgController ones
        // (security review, 3 Dec 2026). See refuseCrossSitePost().
        $this->dispatcher->connect('controller.change_action', ['ahgCorePluginConfiguration', 'refuseCrossSitePost']);

        // Plugin actions that change data but were reachable by a plain GET (a
        // link, an <img>): a GET now gets a confirm page that POSTs (audit, Dec 2026).
        $this->dispatcher->connect('controller.change_action', ['ahgCorePluginConfiguration', 'confirmStateChangingGet']);

        // Sibling of the guard above, for the opposite case: no format asked for,
        // and the module can only answer in XML. /:slug;ead with no sf_format=xml
        // used to be a 500.
        $this->dispatcher->connect('controller.change_action', ['ahgCorePluginConfiguration', 'defaultFormatForXmlOnlyAction']);

        // Base AtoM dereferences route-parse results without checking them in 53
        // places across 13 modules. See sanitisePostedResourceValues().
        //
        // This runs here, during plugin configuration, because it has to mutate
        // $_POST itself. sfWebRequest::initialize() takes a copy
        // ($this->postParameters = $_POST) and only the parameter holder is
        // exposed to the request.filter_parameters event; base binds its forms
        // with $request->getPostParameters(), which returns that untouched copy.
        // Filtering the event therefore has no effect on form binding at all -
        // established the hard way after two guards that appeared correct and
        // changed nothing.
        // Drop posted values that base AtoM will dereference without checking.
        // Done at controller.change_action, not here: the only reliable test is
        // routing->parse(), and routing does not exist during plugin config.
        // See guardPostedResourceValues().
        $this->dispatcher->connect('controller.change_action', ['ahgCorePluginConfiguration', 'guardPostedResourceValues']);

        // Base AtoM's description delete (the Delete button on every record) never
        // sends ahg.information_object.deleted, so the plugins' own rows about the
        // record (custom fields, loans, exhibitions, workflow ...) were left behind.
        // See announceBaseDescriptionDeletes().
        $this->dispatcher->connect('controller.change_action', ['ahgCorePluginConfiguration', 'announceBaseDescriptionDeletes']);

        // After enforceEnabledCulture, which settles the culture this cache entry is read under.
        $this->dispatcher->connect('controller.change_action', ['\AhgCore\Listeners\SettingsCacheGuard', 'check']);

        // Shared edit-form endpoints, used by every descriptive standard.
        // Registered here rather than in ahgInformationObjectManagePlugin so a
        // standard plugin installed on its own has what it declares. See
        // modules/ahgIoForm/actions/actions.class.php.
        $this->dispatcher->connect('routing.load_configuration', [$this, 'loadIoFormRoutes']);

        // Re-register base AtoM's permalink routes on a class that degrades
        // instead of returning 500 when the record's descriptive standard has
        // no renderer here. See AhgSafeMetadataRoute.
        $this->dispatcher->connect('routing.load_configuration', [$this, 'loadSafeMetadataRoutes']);

        $enabledModules = sfConfig::get('sf_enabled_modules', []);

        if (!in_array('ahgIoForm', $enabledModules, true)) {
            $enabledModules[] = 'ahgIoForm';
            sfConfig::set('sf_enabled_modules', $enabledModules);
        }

        // Apply the instance's own timezone, if it has set one. AtoM ships
        // America/Vancouver in locked base config and symfony applies it after
        // plugin initialize(), so this is the first point it will stick.
        // See TimezoneOverride.
        require_once __DIR__.'/../lib/Listeners/TimezoneOverride.php';
        $this->dispatcher->connect('context.load_factories', ['\AhgCore\Listeners\TimezoneOverride', 'apply']);

        // Capture exceptions symfony handles itself.
        //
        // ErrorNotificationService installs set_exception_handler, which only
        // fires for exceptions that reach PHP uncaught. Symfony catches most of
        // them first, renders its own error page and returns 500, so the only
        // record left was the shutdown handler's bare "HTTP 500 Internal Server
        // Error: /index.php/..." with no file, no line and no trace. That is
        // enough to know something failed and nothing else, which cost most of a
        // morning on the repository form.
        //
        // application.throw_exception is symfony's own notification for exactly
        // those. Listening does not change behaviour: nothing is returned, so
        // symfony still renders the page it would have.
        $this->dispatcher->connect('application.throw_exception', ['ahgCorePluginConfiguration', 'logThrownException']);

        // Then, for administrators only, show what broke instead of the generic
        // page. Registered AFTER the logger on purpose: notifyUntil stops at the
        // first listener returning true, and this one does when it takes over the
        // response - so it must not run before the exception has been recorded.
        // logThrownException returns nothing, so it never stops the chain itself.
        require_once __DIR__.'/../lib/Listeners/AdminErrorDetail.php';
        $this->dispatcher->connect('application.throw_exception', ['\AhgCore\Listeners\AdminErrorDetail', 'handle']);

        // Supply the CSRF token wherever CSRF is enforced. See injectCsrfToken().
        $this->dispatcher->connect('response.filter_content', ['ahgCorePluginConfiguration', 'injectCsrfToken']);

        // Render whatever plugins have contributed to AhgNav. See injectNavEntries().
        $this->dispatcher->connect('response.filter_content', ['ahgCorePluginConfiguration', 'injectNavEntries']);

        // Make the CSP helpers available to every template. See AhgCspHelper.php.
        $this->dispatcher->connect('context.load_factories', ['ahgCorePluginConfiguration', 'loadCoreHelpers']);
        // Emails the mail server put off are tried again after a page has gone out.
        require_once __DIR__.'/../lib/Services/EmailService.php';
        $this->dispatcher->connect('context.load_factories', ['\\AhgCore\\Services\\EmailService', 'retryAfterPage']);

        // Apply data-ahg-style declarations. See injectStyleApplier().
        $this->dispatcher->connect('response.filter_content', ['ahgCorePluginConfiguration', 'injectStyleApplier']);
        $this->dispatcher->connect('response.filter_content', ['ahgCorePluginConfiguration', 'injectHandlerShims']);

        // A route into registration from the login screen. Offers whichever
        // registrations the instance actually has, read from the routing table -
        // so it works with the ordinary-account plugin, the researcher one, both,
        // or neither. See LoginRegisterLinkInjector.
        require_once __DIR__.'/../lib/Listeners/LoginRegisterLinkInjector.php';
        $this->dispatcher->connect('response.filter_content', ['\AhgCore\Listeners\LoginRegisterLinkInjector', 'filter']);

        // Background JSON requests must not use up a flash meant for the next page.
        require_once __DIR__.'/../lib/Listeners/FlashKeeper.php';
        $this->dispatcher->connect('response.filter_content', ['\AhgCore\Listeners\FlashKeeper', 'filter']);

        // Attribution in the footer of pages an AHG plugin serves. See injectPluginCredit().
        $this->dispatcher->connect('response.filter_content', ['ahgCorePluginConfiguration', 'injectPluginCredit']);
    }

    /**
     * Attribution line in the footer, on pages an AHG plugin serves.
     *
     * Deliberately not site-wide. Someone who installs one plugin has not handed
     * over their whole site, and stamping a credit onto AtoM's own browse and
     * search pages would claim work that is not ours. The test is therefore the
     * module: if the request is being served out of an ahg*Plugin, the credit
     * appears; otherwise the page is left exactly as AtoM rendered it.
     *
     * Injected here rather than written into templates because the alternative is
     * the same block copied into every template of every plugin, which drifts the
     * moment one of them is edited.
     *
     * Markup carries no style attribute. An enforcing Content Security Policy
     * drops those silently, so the styling comes from Bootstrap classes the theme
     * already ships - see AhgCspHelper.php for the longer version of that story.
     */
    public static function injectPluginCredit($event, $content)
    {
        if (!is_string($content) || false === stripos($content, '</footer>')) {
            return $content;
        }

        // Idempotent: response.filter_content can fire more than once per request.
        if (false !== stripos($content, 'ahg-plugin-credit')) {
            return $content;
        }

        if (!self::isAhgModule()) {
            return $content;
        }

        $credit =
            '<div class="ahg-plugin-credit text-center small text-muted py-2">'
            .'Powered by: '
            .'<a href="https://theahg.co.za/" rel="noopener noreferrer" target="_blank">'
            .'The Archive and Heritage Digital Commons Group</a>'
            .' and '
            .'<a href="https://plainsailingisystems.co.za/" rel="noopener noreferrer" target="_blank">'
            .'Plain Sailing Informations Systems</a>'
            .'</div>';

        // Last thing inside the footer, so it sits under whatever the theme put there.
        $position = strripos($content, '</footer>');

        if (false === $position) {
            return $content;
        }

        return substr($content, 0, $position).$credit.substr($content, $position);
    }

    /**
     * Is this page an AHG plugin's own screen, rather than one of AtoM's?
     *
     * Two tests, and both have to pass.
     *
     * First: the action actually executing must live inside an ahg*Plugin. Taken
     * by reflection on the running action rather than from the module name,
     * because a name alone proves nothing about who is serving it.
     *
     * Second: base AtoM must not ship a module of that name. ahgCorePlugin
     * overrides informationobject, user and settings - all three are AtoM's own
     * module names, so a name-only test put the credit on browse, on the login
     * page and on the home page. Overriding one of AtoM's screens does not make it
     * ours, and claiming it in the footer would be exactly the over-reach this
     * check exists to prevent.
     */
    protected static function isAhgModule()
    {
        try {
            if (!sfContext::hasInstance()) {
                return false;
            }

            $context = sfContext::getInstance();
            $module = $context->getModuleName();

            if (!$module) {
                return false;
            }

            // A module base AtoM also ships is AtoM's screen, override or not.
            $appModuleDir = sfConfig::get('sf_app_module_dir');

            if ($appModuleDir && is_dir($appModuleDir.'/'.$module)) {
                return false;
            }

            $entry = $context->getActionStack()->getLastEntry();

            if (!$entry) {
                return false;
            }

            $file = (new ReflectionClass($entry->getActionInstance()))->getFileName();

            return $file && preg_match('#[/\\\\]plugins[/\\\\]ahg[A-Za-z0-9]*Plugin[/\\\\]#', $file);
        } catch (Throwable $e) {
            // Attribution is never worth a failed request.
            return false;
        }
    }

    /**
     * Apply the declarations carried in data-ahg-style.
     *
     * A style attribute is dropped outright by an enforcing Content Security
     * Policy, and no nonce can rescue it - nonces apply to <style> and <script>
     * elements. A fixed declaration can become a class, but a computed one cannot:
     * a per-record width or an institution's own colour is not knowable when the
     * stylesheet is written.
     *
     * CSP does not cover the CSSOM, so the declaration travels in a data attribute
     * and is set as a property here. That is the one route that keeps a computed
     * value working under the enforcing header.
     *
     * Injected once from core rather than as a script in each of the 178 templates
     * that need it, so a template author writes data-ahg-style and nothing else.
     */
    /**
     * Bind the handler shims that replace inline event attributes.
     *
     * An inline handler (onclick, onsubmit) is an ATTRIBUTE, and a CSP nonce
     * authorises a <script> ELEMENT - it can never cover an attribute. Under a
     * nonce policy every inline handler silently does not run: the button is
     * there, it looks right, and clicking it does nothing. On an enforcing
     * instance that is 683 dead handlers across the suite.
     *
     * Same shape as injectStyleApplier, which already solves the style half of
     * this problem with data-ahg-style.
     *
     * data-ahg-confirm="message"   - ask before proceeding; cancel stops the
     *                                click or the form submit.
     * data-ahg-toggle-column="n"   - toggle the nth column of the nearest table.
     * data-ahg-call="fn|Obj.fn"    - call a global function; arguments in
     *                                data-ahg-a0..n, typed by data-ahg-types
     *                                (see the script), data-ahg-on for the event.
     * data-ahg-action              - print | back | reload | close.
     * data-ahg-prevent             - also cancel the default action.
     * data-ahg-stop                - keep the click from a clickable parent.
     * data-ahg-href / -submit / -click / -set-src / -fullscreen
     * data-ahg-set-target + -set-value, -copy, -copy-to, -mirror, -navigate,
     * -name-next, -show-if-checked, -submit-form, -remove-closest,
     * -toggle-password, -tree-toggle, and data-ahg-onerror (+ data-ahg-fallback)
     *                              for image fallbacks.
     *
     * A call target must be reachable from window: a top-level function or var,
     * or an explicit window.X. A top-level const/let is not (#303).
     */
    public static function injectHandlerShims($event, $content)
    {
        if (!is_string($content)) {
            return $content;
        }

        // On every HTML page, not only pages whose own markup carries a shim
        // attribute: a fragment loaded later (a modal, an AJAX panel) needs the
        // delegated listeners already bound. The marker keeps it to one copy,
        // since response.filter_content can fire more than once.
        if (false !== stripos($content, 'id="ahg-handler-shims"')) {
            return $content;
        }

        if (false === stripos($content, '</body>')) {
            return $content;
        }

        $nonce = sfConfig::get('csp_nonce', '');
        $nonceAttr = $nonce ? ' '.preg_replace('/^nonce=/', 'nonce="', $nonce).'"' : '';

        $js = <<<'SHIMS'
(function () {
  function closest(ev, sel) { return ev.target && ev.target.closest ? ev.target.closest(sel) : null; }

  // --- confirm, on the clicked element or its form --------------------------
  document.addEventListener('click', function (ev) {
    var el = closest(ev, '[data-ahg-confirm]');
    if (el && 'FORM' !== el.tagName && !window.confirm(el.getAttribute('data-ahg-confirm'))) {
      ev.preventDefault();
      ev.stopImmediatePropagation();
    }
  }, true);
  document.addEventListener('submit', function (ev) {
    var form = closest(ev, 'form[data-ahg-confirm]');
    if (form && !window.confirm(form.getAttribute('data-ahg-confirm'))) {
      ev.preventDefault();
      ev.stopImmediatePropagation();
    }
  }, true);

  // --- keep a click from reaching a clickable parent -------------------------
  // For a link inside a collapse header or a clickable row (was
  // onclick="event.stopPropagation()"). Stopped at the document in capture, so
  // the parent's delegated handler never sees it; the link still follows its
  // href, since stopping propagation does not cancel the default action.
  document.addEventListener('click', function (ev) {
    if (closest(ev, '[data-ahg-stop]')) { ev.stopPropagation(); }
  }, true);

  // --- toggle a table column -------------------------------------------------
  // Calls the page's own toggleColumn where it exists (it lives in a nonced
  // block and works; only the attribute calling it was blocked).
  document.addEventListener('click', function (ev) {
    var col = closest(ev, '[data-ahg-toggle-column]');
    if (!col) { return; }
    var idx = parseInt(col.getAttribute('data-ahg-toggle-column'), 10);
    if (isNaN(idx)) { return; }
    if ('function' === typeof window.toggleColumn) { window.toggleColumn(idx); return; }
    var sel = col.getAttribute('data-ahg-toggle-table');
    var table = sel ? document.querySelector(sel) : document.querySelector('table');
    if (!table) { return; }
    table.querySelectorAll('tr').forEach(function (row) {
      var cell = row.children[idx];
      if (cell) { cell.style.display = 'none' === cell.style.display ? '' : 'none'; }
    });
  }, true);

  // --- call a named global function -------------------------------------------
  // For handlers that were a single call. Deliberately NOT eval: the name is
  // resolved as a property path from window, and each argument is either text
  // or one of a fixed set of sentinels, never code.
  //
  //   data-ahg-call="fn" or "Obj.method"
  //   data-ahg-on="click|change|input" (default click)
  //   data-ahg-a0, data-ahg-a1 ...   the argument texts
  //   data-ahg-types="s,n,x,..."      per argument: s string, n number,
  //                                   x JSON if it parses else text,
  //                                   q the value of the field its text selects,
  //                                   this, value, checked, checked01, event, null
  //   data-ahg-arg="this|this.value|this.checked"  (older single-argument form)
  function resolve(path) {
    var parts = path.split('.'), obj = window, owner = window;
    for (var i = 0; i < parts.length; i++) {
      if (null == obj) { return null; }
      owner = obj;
      obj = obj[parts[i]];
    }
    return 'function' === typeof obj ? [obj, owner] : null;
  }
  function argsFor(el, ev) {
    var types = el.getAttribute('data-ahg-types');
    if (null === types) {
      switch (el.getAttribute('data-ahg-arg')) {
        case 'this': return [el];
        case 'this.value': return [el.value];
        case 'this.checked': return [el.checked];
        default: return [];
      }
    }
    return ('' === types ? [] : types.split(',')).map(function (t, i) {
      var raw = el.getAttribute('data-ahg-a' + i);
      switch (t) {
        case 'this': return el;
        case 'value': return el.value;
        case 'checked': return el.checked;
        case 'checked01': return el.checked ? 1 : 0;
        case 'q': var t = document.querySelector(raw); return t ? t.value : '';
        case 'event': return ev;
        case 'null': return null;
        case 'n': return Number(raw);
        case 'x': try { return JSON.parse(raw); } catch (e) { return raw; }
        default: return raw;
      }
    });
  }
  function dispatch(ev) {
    var el = closest(ev, '[data-ahg-call]');
    if (!el || (el.getAttribute('data-ahg-on') || 'click') !== ev.type) { return; }
    var fn = resolve(el.getAttribute('data-ahg-call'));
    if (el.hasAttribute('data-ahg-prevent')) { ev.preventDefault(); }
    if (fn) { fn[0].apply(fn[1], argsFor(el, ev)); }
  }
  ['click', 'change', 'input'].forEach(function (t) { document.addEventListener(t, dispatch, true); });

  // --- small fixed behaviours --------------------------------------------------
  document.addEventListener('click', function (ev) {
    var el = closest(ev, '[data-ahg-action]');
    if (el) {
      switch (el.getAttribute('data-ahg-action')) {
        case 'print': window.print(); break;
        case 'back': history.back(); break;
        case 'reload': location.reload(); break;
        case 'close': window.close(); break;
      }
      if (el.hasAttribute('data-ahg-prevent')) { ev.preventDefault(); }
      return;
    }
    el = closest(ev, '[data-ahg-href]');
    if (el) { window.location = el.getAttribute('data-ahg-href'); return; }
    el = closest(ev, '[data-ahg-remove-closest]');
    if (el) {
      var row = el.closest(el.getAttribute('data-ahg-remove-closest'));
      if (row) { row.remove(); }
      return;
    }
    // Copy a field's value, then show a tick: data-ahg-copy="prev" (the element
    // just before the button) or a selector.
    el = closest(ev, '[data-ahg-copy]');
    if (el) {
      var sel = el.getAttribute('data-ahg-copy');
      var src = 'prev' === sel ? el.previousElementSibling : document.querySelector(sel);
      if (src) {
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(src.value); }
        else { src.select(); document.execCommand('copy'); }
        el.innerHTML = '<i class="fas fa-check"></i>';
      }
      return;
    }
    // Tree node: flip the toggle and show/hide the node's own child list.
    el = closest(ev, '[data-ahg-tree-toggle]');
    if (el) {
      el.classList.toggle('expanded');
      var li = el.closest('li'), ul = li ? li.querySelector(':scope > ul') : null;
      if (ul) { ul.classList.toggle('d-none'); }
      return;
    }
    el = closest(ev, '[data-ahg-fullscreen]');
    if (el) {
      var fs = document.querySelector(el.getAttribute('data-ahg-fullscreen'));
      if (fs && fs.requestFullscreen) { fs.requestFullscreen(); }
      return;
    }
    el = closest(ev, '[data-ahg-toggle-password]');
    if (el) {
      var i = document.querySelector(el.getAttribute('data-ahg-toggle-password'));
      if (i) { i.type = 'password' === i.type ? 'text' : 'password'; }
    }
  }, true);

  // Set another field before anything else acts: a hidden flag telling the form
  // which button submitted it, or a search box filled from a suggestion.
  //   data-ahg-set-target="<selector>" data-ahg-set-value="<value>"
  ['click', 'change'].forEach(function (t) {
    document.addEventListener(t, function (ev) {
      var el = closest(ev, '[data-ahg-set-target]');
      if (!el) { return; }
      var target = document.querySelector(el.getAttribute('data-ahg-set-target'));
      if (target) { target.value = el.getAttribute('data-ahg-set-value') || ''; }
    }, true);
  });

  // Click: submit a named form, or click another element (a hidden file input).
  document.addEventListener('click', function (ev) {
    var el = closest(ev, '[data-ahg-submit]');
    if (el) {
      var spec = el.getAttribute('data-ahg-submit');
      var f = 'this-form' === spec ? (el.form || el.closest('form')) : document.querySelector(spec);
      if (f) { ev.preventDefault(); f.submit(); }
      return;
    }
    // Load this link's target into an image elsewhere (a lightbox), instead of
    // navigating to it.
    el = closest(ev, '[data-ahg-set-src]');
    if (el) {
      var img = document.querySelector(el.getAttribute('data-ahg-set-src'));
      if (img) { ev.preventDefault(); img.src = el.href; }
      return;
    }
    el = closest(ev, '[data-ahg-click]');
    if (el) {
      var c = document.querySelector(el.getAttribute('data-ahg-click'));
      if (c) { ev.preventDefault(); c.click(); }
    }
  });

  // Show another element while this checkbox is ticked.
  document.addEventListener('change', function (ev) {
    var el = closest(ev, '[data-ahg-show-if-checked]');
    if (el) {
      var t = document.querySelector(el.getAttribute('data-ahg-show-if-checked'));
      if (t) { t.style.display = el.checked ? 'block' : 'none'; }
    }
  }, true);

  // Navigate on change: location = prefix + value + suffix, or
  // data-ahg-navigate-empty when the value is empty.
  document.addEventListener('change', function (ev) {
    var el = closest(ev, '[data-ahg-navigate]');
    if (el) {
      window.location.href = '' === el.value && el.hasAttribute('data-ahg-navigate-empty')
        ? el.getAttribute('data-ahg-navigate-empty')
        : el.getAttribute('data-ahg-navigate') + el.value + (el.getAttribute('data-ahg-navigate-suffix') || '');
    }
  }, true);

  // Copy this field's value into another field (colour picker <-> text box).
  document.addEventListener('change', function (ev) {
    var el = closest(ev, '[data-ahg-copy-to]');
    if (el) {
      var t = document.querySelector(el.getAttribute('data-ahg-copy-to'));
      if (t) { t.value = el.value; }
    }
  }, true);

  // Name the next field after this select's value (field-search rows: pick a
  // field, and the input beside it submits under that field's name).
  document.addEventListener('change', function (ev) {
    var el = closest(ev, '[data-ahg-name-next]');
    if (el && el.nextElementSibling) { el.nextElementSibling.name = el.value; }
  }, true);

  // Mirror a range/input value into another element's text as it moves.
  document.addEventListener('input', function (ev) {
    var el = closest(ev, '[data-ahg-mirror]');
    if (el) {
      var t = document.querySelector(el.getAttribute('data-ahg-mirror'));
      if (t) { t.textContent = el.value; }
    }
  }, true);

  // Submit the owning form on change. requestSubmit() so submit handlers and
  // native validation still run.
  document.addEventListener('change', function (ev) {
    var el = closest(ev, '[data-ahg-submit-form]');
    if (!el) { return; }
    var form = el.form || el.closest('form');
    if (!form) { return; }
    if ('function' === typeof form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
  }, true);

  // --- image fallbacks (replaces onerror) ---------------------------------------
  //   data-ahg-onerror="hide | hide-parent | hide-show-next | src | parent-html"
  //   data-ahg-fallback="<url or html>"   for src / parent-html
  // error does not bubble, so listen in capture; and an image can fail before
  // this script has run, so already-broken images are swept on load too.
  function fallback(img) {
    if (!img.hasAttribute('data-ahg-onerror')) { return; }
    var mode = img.getAttribute('data-ahg-onerror');
    var val = img.getAttribute('data-ahg-fallback') || '';
    img.removeAttribute('data-ahg-onerror');   // once, like this.onerror = null
    switch (mode) {
      case 'hide': img.style.display = 'none'; break;
      case 'hide-parent': if (img.parentElement) { img.parentElement.style.display = 'none'; } break;
      case 'hide-show-next':
        img.style.display = 'none';
        if (img.nextElementSibling) { img.nextElementSibling.style.display = 'flex'; }
        break;
      case 'src': img.src = val; break;
      case 'parent-html': if (img.parentElement) { img.parentElement.innerHTML = val; } break;
    }
  }
  document.addEventListener('error', function (ev) {
    if (ev.target && ev.target.tagName === 'IMG') { fallback(ev.target); }
  }, true);
  function sweep(root) {
    root = root && root.querySelectorAll ? root : document;
    var imgs = [].slice.call(root.querySelectorAll('img[data-ahg-onerror]'));
    if (root.matches && root.matches('img[data-ahg-onerror]')) { imgs.push(root); }
    imgs.forEach(function (img) {
      if (img.complete && 0 === img.naturalWidth && img.getAttribute('src')) { fallback(img); }
    });
  }
  document.addEventListener('DOMContentLoaded', function () { sweep(document); });
  window.addEventListener('load', function () { sweep(document); });
  // Markup built by script is often assembled detached and inserted later; an
  // image that failed while detached fired its error where no listener could
  // see it. Check each inserted subtree once it is in the page.
  if (window.MutationObserver) {
    new MutationObserver(function (records) {
      records.forEach(function (r) {
        r.addedNodes.forEach(function (n) { if (1 === n.nodeType) { sweep(n); } });
      });
    }).observe(document.documentElement, { childList: true, subtree: true });
  }
})();
SHIMS;

        $block = '<script id="ahg-handler-shims"'.$nonceAttr.'>'.$js.'</script>';

        // In the head, so the listeners exist before any image can fail or any
        // control can be used; fragments without a head fall back to the body.
        $pos = stripos($content, '</head>');
        if (false === $pos) {
            $pos = strripos($content, '</body>');
        }

        return false === $pos ? $content.$block : substr_replace($content, $block."\n", $pos, 0);
    }

    public static function injectStyleApplier($event, $content)
    {
        // Every HTML page, for the same reason as the handler shims: content
        // added after load carries data-ahg-style too. One copy per page.
        if (!is_string($content) || false !== stripos($content, 'id="ahg-style-applier"')) {
            return $content;
        }

        if (false === stripos($content, '</body>')) {
            return $content;
        }

        $nonce = sfConfig::get('csp_nonce', '');
        $nonceAttr = $nonce ? ' '.preg_replace('/^nonce=/', 'nonce="', $nonce).'"' : '';

        // setProperty rather than assigning cssText or the style attribute:
        // writing the attribute back would be blocked by exactly the policy this
        // exists to work with. Custom properties (--foo) are handled too, which
        // is why the name is passed through untouched.
        $js = <<<'APPLIER'
(function () {
  // Give the page nonce to <style> elements that scripts create, so libraries
  // that inject their own CSS (3d-force-graph, Mirador) work without
  // style-src 'unsafe-inline'. Only script-created elements pass through here;
  // a <style> smuggled into the markup still has no nonce and is still refused.
  var nonce = document.currentScript && document.currentScript.nonce;
  if (nonce) {
    var stamp = function (n) { if (n && 'STYLE' === n.nodeName && !n.nonce) { n.nonce = nonce; } return n; };
    var append = Node.prototype.appendChild, insert = Node.prototype.insertBefore;
    Node.prototype.appendChild = function (n) { return append.call(this, stamp(n)); };
    Node.prototype.insertBefore = function (n, r) { return insert.call(this, stamp(n), r); };
  }

  function applyEl(el) {
    var decls = el.getAttribute('data-ahg-style');
    el.removeAttribute('data-ahg-style');
    if (!decls) { return; }
    decls.split(';').forEach(function (decl) {
      var i = decl.indexOf(':');
      if (i < 1) { return; }
      var name = decl.slice(0, i).trim();
      var value = decl.slice(i + 1).trim();
      var important = /!\s*important$/i.test(value);
      if (important) { value = value.replace(/!\s*important$/i, '').trim(); }
      if (!name || !value) { return; }
      try { el.style.setProperty(name, value, important ? 'important' : ''); } catch (e) {}
    });
  }
  function apply(root) {
    if (root.hasAttribute && root.hasAttribute('data-ahg-style')) { applyEl(root); }
    if (root.querySelectorAll) { root.querySelectorAll('[data-ahg-style]').forEach(applyEl); }
  }

  // Watch from the head. The parser delivers pending mutation records before it
  // runs each script, so every element has its declarations applied before any
  // later script can read them - the same guarantee a real style attribute gave.
  // It also covers content added after load: modals, autocompletes, AJAX panels.
  if (window.MutationObserver) {
    new MutationObserver(function (records) {
      records.forEach(function (r) {
        r.addedNodes.forEach(function (n) { if (1 === n.nodeType) { apply(n); } });
      });
    }).observe(document.documentElement, { childList: true, subtree: true });
  }
  apply(document);
  document.addEventListener('DOMContentLoaded', function () { apply(document); });
})();
APPLIER;

        $script = '<script id="ahg-style-applier"'.$nonceAttr.'>'.$js.'</script>';

        // The applier hides nothing itself, so an element meant to start hidden
        // is also hidden from CSS until its declarations are applied - after which
        // the attribute is gone, this rule stops matching, and scripts toggle
        // display exactly as they did with an inline style.
        $prehide = '<style id="ahg-style-prehide"'.$nonceAttr.'>'
            .'[data-ahg-style*="display:none"],[data-ahg-style*="display: none"]{display:none}'
            .'[data-ahg-style*="visibility:hidden"],[data-ahg-style*="visibility: hidden"]{visibility:hidden}'
            .'</style>';

        // In the head, so it is watching before the body is parsed. Pages with no
        // head (fragments with a body) fall back to the end of the body.
        $head = stripos($content, '</head>');
        if (false !== $head) {
            return substr_replace($content, $prehide.$script."\n", $head, 0);
        }
        $pos = stripos($content, '</body>');

        return substr($content, 0, $pos).$prehide.$script.substr($content, $pos);
    }

    /**
     * Load ahgCorePlugin's template helpers.
     *
     * AhgCsp gives templates ahg_style_block() and ahg_script_block(), which emit
     * inline CSS and JavaScript carrying the CSP nonce. Loaded centrally so that
     * writing a correct inline style is the path of least resistance: every
     * instance of this being got wrong so far has been an author not knowing the
     * rule rather than disagreeing with it, and an unnonced <style> fails
     * silently, which is the worst way for a convention to be enforced.
     */
    public static function loadCoreHelpers($event)
    {
        try {
            $event->getSubject()->getConfiguration()->loadHelpers(['AhgCsp']);
        } catch (Throwable $e) {
            // A missing helper must not take down the request.
        }
    }

    /**
     * Put contributed navigation entries into the stock AtoM menus.
     *
     * AhgNav has always let a plugin register its own entries, but nothing
     * rendered them outside ahgThemeB5Plugin - so on a stock AtoM an installed
     * plugin had no way into the navigation at all. ahgFeedbackPlugin was
     * reachable at /feedback and invisible from every menu; ahgPreservationPlugin
     * had no entry of any kind. A plugin nobody can find is a plugin nobody uses.
     *
     * Two targets, both present in stock AtoM 2.9 and 2.10:
     *
     *   quick-links-menu  management entries. It exists in the top navigation
     *                     and ships with nothing under its heading, which is
     *                     exactly what it is for.
     *   browse-menu       browse entries, alongside AtoM's own seven.
     *
     * Skipped entirely when ahgThemeB5Plugin is enabled: that theme renders its
     * own Manage menu from the same registry, and both firing would duplicate
     * every entry.
     */
    public static function injectNavEntries($event, $content)
    {
        if (!is_string($content) || false === stripos($content, 'quick-links-menu')) {
            return $content;
        }

        if (!class_exists('AhgNav', false)) {
            return $content;
        }

        try {
            $configuration = sfProjectConfiguration::getActive();

            if ($configuration && in_array('ahgThemeB5Plugin', $configuration->getPlugins(), true)) {
                return $content;
            }

            $user = sfContext::hasInstance() ? sfContext::getInstance()->getUser() : null;
        } catch (Throwable $e) {
            return $content;
        }

        foreach ([
            'manage' => 'quick-links-menu',
            'browse' => 'browse-menu',
        ] as $group => $anchor) {
            $items = AhgNav::resolved($group, $user);

            if (!$items) {
                continue;
            }

            // Unsectioned entries first, then each section together (sort is stable).
            uasort($items, static fn ($x, $y) => strcmp((string) ($x['section'] ?? ''), (string) ($y['section'] ?? '')));
            $html = '';
            $section = '';

            foreach ($items as $item) {
                // A plugin's own heading (e.g. "Used inside records", catalog #292).
                if (!empty($item['section']) && $item['section'] !== $section) {
                    $section = (string) $item['section'];
                    $html .= '<li><hr class="dropdown-divider"></li><li><h6 class="dropdown-header">'
                        .htmlspecialchars($section, ENT_QUOTES, 'UTF-8').'</h6></li>';
                }
                $badge = empty($item['badgeCount'])
                    ? ''
                    : ' <span class="badge bg-secondary">'.(int) $item['badgeCount'].'</span>';

                $html .= sprintf(
                    '<li><a class="dropdown-item" href="%s">%s%s</a></li>',
                    htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'),
                    $badge
                );
            }

            // Append inside the target <ul>, so the entries sit under the
            // heading AtoM already renders rather than replacing anything.
            $content = preg_replace(
                '#(<ul[^>]*aria-labelledby="'.preg_quote($anchor, '#').'"[^>]*>)(.*?)(</ul>)#s',
                '$1$2'.str_replace('\\', '\\\\', $html).'$3',
                $content,
                1
            );
        }

        return $content;
    }

    /**
     * Put the CSRF token on the page, because the framework enforces it.
     *
     * CsrfService rejects unsafe requests that arrive without a token, and the
     * browser gets that token from <meta name="csrf-token">. Only
     * ahgThemeB5Plugin's _layout_start.php ever emitted it. Enforcement therefore
     * shipped in the framework while supply shipped in the theme, and an install
     * without the theme enforced a token nothing could provide: every AJAX POST
     * in every AHG plugin came back 403 "CSRF token validation failed". Found on
     * ahgBackupPlugin, whose buttons all failed this way.
     *
     * The injected script is the theme's, verbatim. It reads the meta and adds
     * the token to fetch, XMLHttpRequest and posted forms, and it opens with
     * "if (!t) return" - so with no meta it silently did nothing, which is why
     * this failed quietly rather than loudly.
     *
     * Skipped when the theme has already done it, so the two never both fire.
     */
    public static function injectCsrfToken($event, $content)
    {
        if (!is_string($content) || '' === $content) {
            return $content;
        }

        // Only complete HTML documents. JSON and partials have no head to patch.
        if (false === stripos($content, '</head>')) {
            return $content;
        }

        if (false !== stripos($content, 'name="csrf-token"')) {
            return $content;
        }

        if (!class_exists('\AtomFramework\Services\CsrfService')) {
            return $content;
        }

        try {
            $meta = \AtomFramework\Services\CsrfService::getMetaTag();
        } catch (Throwable $e) {
            // A missing token must not cost the page.
            return $content;
        }

        // Inline scripts are dropped silently without the nonce under this
        // project's CSP, which would leave the meta present and useless.
        $nonce = sfConfig::get('csp_nonce', '');
        $nonceAttr = $nonce ? ' '.preg_replace('/^nonce=/', 'nonce="', $nonce).'"' : '';

        $js = '(function(){var m=document.querySelector(\'meta[name="csrf-token"]\');var t=m?m.getAttribute(\'content\'):\'\';if(!t)return;var u=/^(POST|PUT|DELETE|PATCH)$/i;function so(x){try{return new URL(x,window.location.href).origin===window.location.origin;}catch(e){return true;}}if(window.fetch){var f=window.fetch;window.fetch=function(i,n){n=n||{};var url=(typeof i===\'string\')?i:(i&&i.url)||\'\';var mth=n.method||(typeof i===\'object\'&&i.method)||\'GET\';if(u.test(mth)&&so(url)){var h=new Headers(n.headers||(typeof i===\'object\'&&i.headers)||{});if(!h.has(\'X-CSRF-TOKEN\'))h.set(\'X-CSRF-TOKEN\',t);n.headers=h;}return f.call(this,i,n);};}var o=XMLHttpRequest.prototype.open,s=XMLHttpRequest.prototype.send;XMLHttpRequest.prototype.open=function(m2,url){this.__csrf=u.test(m2||\'\')&&so(url||\'\');return o.apply(this,arguments);};XMLHttpRequest.prototype.send=function(){if(this.__csrf){try{this.setRequestHeader(\'X-CSRF-TOKEN\',t);}catch(e){}}return s.apply(this,arguments);};function af(fm){if(!fm||fm.tagName!==\'FORM\')return;if((fm.getAttribute(\'method\')||\'GET\').toUpperCase()!==\'POST\')return;if(!so(fm.getAttribute(\'action\')||window.location.href))return;if(fm.querySelector(\'input[name="_ahg_csrf_token"]\'))return;if(fm.querySelector(\'input[name="_csrf_token"]\'))return;var el=document.createElement(\'input\');el.type=\'hidden\';el.name=\'_ahg_csrf_token\';el.value=t;fm.appendChild(el);}document.addEventListener(\'submit\',function(e){af(e.target);},true);var fsub=HTMLFormElement.prototype.submit;HTMLFormElement.prototype.submit=function(){af(this);return fsub.apply(this,arguments);};})();';

        $injection = "\n    ".$meta."\n    <script".$nonceAttr.">".$js."</script>\n";

        $pos = stripos($content, '</head>');

        return substr($content, 0, $pos).$injection.substr($content, $pos);
    }

    /**
     * Register the framework autoloader and the routing classes named by string.
     *
     * This is what lets the AHG plugins run on an unmodified AtoM.
     *
     * AtoM already enables plugins from the database: sfPluginAdminPlugin is in
     * AtoM's own hardcoded list, and its initialize() reads the `plugins` setting
     * and calls enablePlugins() on the list it finds. So the plugins themselves
     * need no change to ProjectConfiguration at all - they are already being
     * enabled. What was missing was only the autoloader: every AHG plugin
     * references AtomFramework\* classes, and without vendor/autoload plus the
     * PSR-4 prefixes those are undefined, so the first plugin configuration to
     * name one fatals and the whole response comes back empty with a 200.
     *
     * Doing it here rather than in ProjectConfiguration means an AtoM install
     * needs no modified files. bootstrap.php guards itself with
     * ATOM_FRAMEWORK_LOADED, so an instance whose ProjectConfiguration still
     * calls it is unaffected.
     *
     * Ordering matters: this must run before any other AHG plugin's
     * initialize(). ExtensionManager keeps ahgCorePlugin ahead of its siblings
     * in the `plugins` setting for that reason.
     */
    public static function bootstrapFramework(string $rootDir): void
    {
        // The framework ships from two places: as atom-framework/ beside the AtoM
        // root, which is how PSIS and Heratio run it, and packaged as
        // plugins/ahgRuntimePlugin, which is what bin/build-runtime-plugin
        // generates for a customer install. Only the first was looked for here,
        // and the miss returned silently - so a packaged install loaded every
        // plugin and registered every route, then died on the first database call
        // with "connection() on null" and nothing to point at the cause.
        $frameworkDir = null;

        foreach ([
            $rootDir.'/atom-framework',
            $rootDir.'/plugins/ahgRuntimePlugin',
        ] as $candidate) {
            if (file_exists($candidate.'/bootstrap.php')) {
                $frameworkDir = $candidate;

                break;
            }
        }

        if (null === $frameworkDir) {
            return;
        }

        require_once $frameworkDir.'/bootstrap.php';

        // Routes are declared with classes named as strings, which RouteLoader
        // instantiates when routing.load_configuration fires. They live in
        // .class.php files in the global namespace, so PSR-4 does not reach
        // them and the autoloader registered above is not enough. Missing, the
        // first plugin route takes down every page rather than one route.
        //
        // The Qubit parents must exist before the AHG subclasses extend them.
        foreach (['QubitRoute', 'QubitMetadataRoute'] as $class) {
            $path = $rootDir.'/lib/routing/'.$class.'.class.php';

            if (!class_exists($class, false) && file_exists($path)) {
                require_once $path;
            }
        }

        foreach (['AhgMetadataRoute', 'AhgSafeMetadataRoute', 'AddActionRoute', 'SafeRequestRoute'] as $class) {
            if (class_exists($class, false)) {
                continue;
            }

            foreach ([
                $frameworkDir.'/src/Routing/'.$class.'.class.php',
                $rootDir.'/lib/routing/'.$class.'.class.php',
            ] as $path) {
                if (file_exists($path)) {
                    require_once $path;

                    break;
                }
            }
        }
    }

    /**
     * Return 404 when the requested format has no template in the target module.
     *
     * Symfony resolves the template path to an empty string when a module ships
     * no template for the requested format, and sfPHPView::renderFile() then runs
     * require('') and fatals. Because there is an ob_start() immediately above
     * that require, the buffer is discarded and the caller gets either a blank
     * HTTP 200 or a bare 500 rather than an error page - and the log fills with
     * "Failed opening required '/'".
     *
     * Reached by malformed export URLs only, never by the UI. The supported
     * syntax is the semicolon form (/<slug>;ead?sf_format=xml), which routes to
     * sfEadPlugin and works correctly; the query-string form (?template=ead)
     * never populates the route's template parameter, so the module stays on the
     * record's display standard, which has no XML template. A 404 is the honest
     * answer: that representation does not exist.
     *
     * Fails open - if the template directories cannot be resolved, the request
     * proceeds untouched.
     *
     * @param sfEvent $event
     */
    public static function refuseUnavailableFormat($event)
    {
        // Refuse at most once per request. Throwing a second time would do it
        // from inside the forward the first throw caused, which is the failure
        // described below.
        static $refused = false;

        $module = $event['module'] ?? null;
        if (empty($module)) {
            return;
        }

        try {
            $context = sfContext::getInstance();
            $request = $context ? $context->getRequest() : null;
            if (!$request) {
                return;
            }

            $format = $request->getParameter('sf_format');
            if (empty($format) || 'html' === $format) {
                return;
            }

            // Never refuse symfony's own internal pages.
            //
            // A 404 from anywhere - this guard or the action itself - forwards to
            // error_404_module, which settings.yml sets to "admin". That forward
            // fires controller.change_action again with sf_format still set, and
            // the admin module ships no non-HTML template at all. So the guard
            // refused the very page symfony was rendering to report the first
            // 404, throwing from inside the ob_start() above
            // sfPHPView::renderFile(). The buffer is discarded and the caller
            // gets a 0-byte HTTP 200 instead of the 404 - which is exactly the
            // blank 200 this guard exists to prevent, caused by the guard.
            //
            // Measured on PSIS 2026-08-15: every non-HTML format on a museum
            // record returned 200 with an empty body.
            //
            // Force HTML for these instead, so the error template resolves and
            // the status code is actually delivered. Matched on module AND
            // action, because "admin" is a real module whose other actions must
            // keep whatever formats they support.
            $action = $event['action'] ?? null;
            $internal = [
                [sfConfig::get('sf_error_404_module'), sfConfig::get('sf_error_404_action', 'error404')],
                [sfConfig::get('sf_secure_module'), sfConfig::get('sf_secure_action', 'secure')],
                [sfConfig::get('sf_login_module'), sfConfig::get('sf_login_action', 'login')],
                [sfConfig::get('sf_module_disabled_module'), sfConfig::get('sf_module_disabled_action', 'disabled')],
            ];

            foreach ($internal as $pair) {
                if ($module === $pair[0] && $action === $pair[1]) {
                    $request->setRequestFormat('html');
                    $request->setParameter('sf_format', 'html');

                    return;
                }
            }

            if ($refused) {
                // Already refused this request; this is a forward off the back of
                // it. Let it render rather than throwing again.
                $request->setRequestFormat('html');
                $request->setParameter('sf_format', 'html');

                return;
            }

            if (self::moduleHasFormatTemplate($module, $format)) {
                return;
            }

            // Reset to HTML before raising: the 404 page is itself rendered
            // through the view layer, so leaving the format as (say) xml makes
            // the error template lookup fail exactly the same way and the caller
            // gets a blank 200 instead of a 404.
            $request->setRequestFormat('html');
            $request->setParameter('sf_format', 'html');
            $refused = true;
        } catch (\Throwable $e) {
            return; // never let the guard break the request
        }

        // Deliberately outside the try: this must propagate, not be swallowed.
        throw new sfError404Exception(sprintf(
            'No "%s" representation exists for module "%s".',
            $format,
            $module
        ));
    }

    /**
     * Whether a module ships at least one template for the given format.
     *
     * Returns true when it cannot be determined, so an unexpected condition
     * lets the request through rather than 404ing it.
     */
    /**
     * Serve XML when a module/action can ONLY render XML and no format was asked for.
     *
     * `/:slug;ead` resolves to sfEadPlugin/index, which ships indexSuccess.xml.php
     * and no plain indexSuccess.php. With sf_format absent symfony defaults to
     * html, finds no template and raises "The template indexSuccess.php does not
     * exist or is unreadable in ''" - an HTTP 500 on a URL a crawler will happily
     * follow. Observed on PSIS and archaeology, recurring in ahg_error_log.
     *
     * The record page's own link is correct - urlForEadExport() appends
     * sf_format=xml - so this only affects hand-typed and crawled URLs. Answering
     * with the EAD is better than the clean 404 the alternative would give.
     *
     * The complementary case (a format WAS asked for and no such template exists)
     * belongs to refuseUnavailableFormat(), which returns early when the format is
     * empty or html. The two cannot both act on one request.
     *
     * Cannot be fixed where it breaks: the template lives in plugins/sfEadPlugin
     * and the routing in lib/, both base AtoM.
     */
    public static function defaultFormatForXmlOnlyAction($event)
    {
        try {
            $module = $event['module'] ?? null;
            $action = $event['action'] ?? null;
            if (empty($module) || empty($action)) {
                return;
            }

            $context = sfContext::getInstance();
            $request = $context ? $context->getRequest() : null;
            if (!$request) {
                return;
            }

            $format = $request->getParameter('sf_format');
            if (!empty($format) && 'html' !== $format) {
                return; // an explicit format - refuseUnavailableFormat's business
            }

            // Only step in where HTML genuinely cannot be rendered but XML can.
            // Checking the specific action, not the module: a module may hold an
            // XML template for one action and HTML for another.
            if (self::actionHasTemplate($module, $action, null)) {
                return;
            }
            if (!self::actionHasTemplate($module, $action, 'xml')) {
                return; // neither - let symfony report it as it always has
            }

            $request->setRequestFormat('xml');
            $request->setParameter('sf_format', 'xml');
        } catch (\Throwable $e) {
            return; // never let this break a request
        }
    }

    /**
     * Does $module hold a template for $action in $format (null meaning plain HTML)?
     */
    private static function actionHasTemplate($module, $action, $format = null)
    {
        // Both go into a filesystem path; keep them to a safe character set.
        if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', (string) $action)) {
            return true;
        }
        if (null !== $format && !preg_match('/^[a-z0-9]{1,16}$/i', (string) $format)) {
            return true;
        }

        $file = $action.'Success.'.(null === $format ? '' : $format.'.').'php';

        try {
            $dirs = sfContext::getInstance()->getConfiguration()->getTemplateDirs($module);
        } catch (\Throwable $e) {
            return true; // unknown - assume it exists rather than act on a guess
        }

        foreach ((array) $dirs as $dir) {
            if (is_file(rtrim($dir, '/').'/'.$file)) {
                return true;
            }
        }

        return false;
    }

    private static function moduleHasFormatTemplate($module, $format)
    {
        // Formats are used to build a glob; a value outside this safe character
        // set cannot name a template, so it is refused as unavailable.
        if (!is_string($format) || !preg_match('/^[a-z0-9]{1,16}$/iD', $format)) {
            return false;
        }

        try {
            $dirs = sfContext::getInstance()->getConfiguration()->getTemplateDirs($module);
        } catch (\Throwable $e) {
            return true;
        }

        foreach ((array) $dirs as $dir) {
            if (is_dir($dir) && glob(rtrim($dir, '/').'/*.'.$format.'.php')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Answer 404 when default/fullTreeView is requested directly.
     *
     * @param sfEvent $event
     */
    /**
     * Refuse a state-changing request that a browser says came from another
     * site. The framework's token check only ran in AhgController, so actions
     * built on sfAction/sfActions had no CSRF protection beyond what their own
     * forms carried. Browsers always send Origin (or Referer) on such requests,
     * and a page on another site cannot forge it. API clients (bearer token, API
     * key) and the SAML sign-in reply are exempt, as in CsrfService::isExempt().
     * Fails open on error, so a fault here cannot take the site down.
     */
    public static function refuseCrossSitePost($event)
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            if (!class_exists('\\AtomFramework\\Services\\CsrfService')
                || !\AtomFramework\Services\CsrfService::isCrossSite()
                || \AtomFramework\Services\CsrfService::isExempt()) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        error_log('csrf.cross_site_refused: '.($_SERVER['REQUEST_METHOD'] ?? '').' '.($_SERVER['REQUEST_URI'] ?? '').' from '.($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''));
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Request refused: it was sent from another site.';
        exit;
    }

    /**
     * Plugin actions that delete, revoke, approve, toggle, send or run something
     * and do not check the request method themselves (audit, 4 Dec 2026). Keys are
     * module names, values action names, both as routed. Base AtoM modules are not
     * listed: their behaviour stays as shipped.
     */
    private const STATE_CHANGING_ACTIONS = [
        'research' => ['approveResearcher', 'rejectResearcher'],
        'securityClearance' => ['revoke', 'revokeAccess'],
        'accessRequest' => ['removeApprover'],
        'model3d' => ['delete'],
        'extendedRights' => ['clear'],
        'workflow' => ['deleteWorkflow', 'deleteStep'],
        'sharepoint' => ['driveDelete', 'ruleDelete', 'ruleRun'],
        'privacyAdmin' => ['jurisdictionToggle', 'jurisdictionDelete'],
        'reportBuilder' => ['scheduleDelete', 'deleteTemplate'],
        'dedupe' => ['ruleDelete', 'dismiss'],
        'kbartVendor' => ['toggle', 'delete'],
        'z3950' => ['delete'],
        'rightsAdmin' => ['removeTkLabel'],
        'forms' => ['fieldDelete'],
        'cco' => ['provenanceDelete'],
        'provenance' => ['deleteDocument'],
        'icip' => ['communityDelete'],
        'media' => ['deleteSnippet'],
        'mediaSettings' => ['clearQueue'],
        'doi' => ['queueRetry'],
        'ricDashboard' => ['ajaxResync', 'ajaxSync', 'ajaxClearQueueItem'],
        'registry' => ['adminNewsletterSend', 'adminGroupEmail', 'myInstitutionInstanceDelete', 'adminDropdownDelete'],
        'cart' => ['remove'],
        'favorites' => ['remove'],
        'ahgSettings' => ['reset'],
        'searchEnhancement' => ['deleteSavedSearch'],
        'spectrum' => ['photoDelete', 'privacyTemplateDelete'],
        'heritageAdmin' => ['standardToggle', 'standardDelete', 'ruleToggle'],
        'aiCondition' => ['apiClientTrainingToggle', 'apiClientApproveTraining'],
        'integrity' => ['apiPolicyToggle', 'apiPolicyDelete', 'apiAlertDelete'],
        'dataMigration' => ['deleteMapping', 'cancelJob'],
    ];

    /**
     * A GET or HEAD to one of the actions above changes nothing. A browser gets a
     * small page with a Confirm button that repeats the request as a POST (with the
     * CSRF token), so existing links keep working with one extra click and an <img>
     * or a link on another site can no longer trigger them. Script callers get 405.
     */
    public static function confirmStateChangingGet($event)
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ('GET' !== $method && 'HEAD' !== $method) {
            return;
        }
        $actions = self::STATE_CHANGING_ACTIONS[$event['module'] ?? ''] ?? null;
        if (!$actions || !in_array(strtolower((string) ($event['action'] ?? '')), array_map('strtolower', $actions), true)) {
            return;
        }

        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $isScript = 'xmlhttprequest' === strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''))
            || (false !== stripos($accept, 'application/json') && false === stripos($accept, 'text/html'));
        http_response_code($isScript ? 405 : 200);
        header('Allow: POST');
        header('Cache-Control: no-store');
        if ($isScript) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'POST required']);
            exit;
        }

        $token = '';
        try {
            $token = \AtomFramework\Services\CsrfService::generateToken();
        } catch (\Throwable $e) {
        }
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $url = $_SERVER['REQUEST_URI'] ?? '/';
        $back = $_SERVER['HTTP_REFERER'] ?? '/';
        $back = (0 === strpos($back, '/') || \AtomFramework\Services\CsrfService::isSameOrigin()) ? $back : '/';
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>Confirm</title></head><body style="font-family:Arial,sans-serif;max-width:36rem;margin:4rem auto;padding:0 1rem">'
            .'<h1 style="font-size:1.4rem">Please confirm</h1>'
            .'<p>This action changes data. Confirm to continue, or go back.</p>'
            .'<form method="post" action="'.$e($url).'">'
            .'<input type="hidden" name="'.$e(\AtomFramework\Services\CsrfService::FIELD_NAME).'" value="'.$e($token).'">'
            .'<button type="submit" style="padding:.5rem 1.2rem">Confirm</button> '
            .'<a href="'.$e($back).'" style="margin-left:1rem">Go back</a></form></body></html>';
        exit;
    }

    /**
     * Before base AtoM's informationobject/delete runs on a DELETE request, note
     * the record and every description under it (base deletes the whole branch);
     * when the request ends, send ahg.information_object.deleted for each one that
     * is gone, as InformationObjectCrudService::delete does for the plugin's own
     * delete. Nothing is sent when the delete did not happen (form refused).
     * Fails open: an error here never breaks the delete.
     */
    public static function announceBaseDescriptionDeletes($event)
    {
        try {
            if ('informationobject' !== ($event['module'] ?? null) || 'delete' !== ($event['action'] ?? null)) {
                return;
            }
            $context = sfContext::getInstance();
            if (!$context->getRequest()->isMethod('delete')) {
                return;
            }
            $slug = (string) $context->getRequest()->getParameter('slug');
            $io = '' === $slug ? null : \Illuminate\Database\Capsule\Manager::table('slug as s')
                ->join('information_object as i', 'i.id', '=', 's.object_id')
                ->where('s.slug', $slug)->first(['i.lft', 'i.rgt']);
            if (!$io || null === $io->lft) {
                return;
            }
            $ids = \Illuminate\Database\Capsule\Manager::table('information_object')
                ->whereBetween('lft', [(int) $io->lft, (int) $io->rgt])->pluck('id')->map(fn ($id) => (int) $id)->all();
            $dispatcher = $context->getEventDispatcher();
            register_shutdown_function(static function () use ($ids, $dispatcher) {
                try {
                    $left = \Illuminate\Database\Capsule\Manager::table('information_object')->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
                    foreach (array_diff($ids, $left) as $id) {
                        $dispatcher->notify(new sfEvent(null, 'ahg.information_object.deleted', ['id' => $id]));
                    }
                } catch (\Throwable $e) {
                    error_log('description delete clean-up: '.$e->getMessage());
                }
            });
        } catch (\Throwable $e) {
            error_log('description delete clean-up: '.$e->getMessage());
        }
    }

    public static function refuseDirectFullTreeView($event)
    {
        if ('default' === ($event['module'] ?? null) && 'fullTreeView' === ($event['action'] ?? null)) {
            throw new sfError404Exception('default/fullTreeView has no page of its own.');
        }
    }

    /**
     * Runs before every action (controller.change_action). Two HTTP-500 guards,
     * both fail open (any error here must never break the request):
     *   1. Reset a non-enabled request culture to the default (else term/actor/IO
     *      browse sorts on an unmapped OpenSearch culture field and 500s).
     *   2. Force HTML for the actor show action when an unsupported format is
     *      requested (the base actor module has no non-HTML template, so
     *      ?sf_format=xml from crawlers throws sfRenderException -> 500).
     */
    public static function enforceEnabledCulture($event)
    {
        try {
            $context = sfContext::getInstance();
            if (!$context || !$context->getUser()) {
                return;
            }
            $request = $context->getRequest();

            // --- Guard 2: authority-record show with an unsupported (non-HTML) format ---
            // Actor/authority pages render via the ISAAR/ISDIAH/ISDF plugin modules,
            // which have no non-HTML template - so ?sf_format=xml (appended by crawlers)
            // throws sfRenderException -> HTTP 500. Force HTML for them. IO/EAD xml
            // export (informationobject module) is deliberately not in this list.
            $authorityModules = ['sfIsaarPlugin', 'sfIsdiahPlugin', 'sfIsdfPlugin'];
            if ($request && in_array($event['module'] ?? null, $authorityModules, true) && 'index' === ($event['action'] ?? null)) {
                $fmt = $request->getParameter('sf_format');
                if (!empty($fmt) && 'html' !== $fmt) {
                    $request->setRequestFormat('html');
                    $request->setParameter('sf_format', 'html');
                }
            }

            // --- Guard 1: non-enabled request culture ---
            $enabled = self::enabledCultures();
            if (empty($enabled)) {
                return; // no allow-list resolvable -> leave culture untouched
            }

            $user = $context->getUser();

            // Prefer an explicit ?sf_culture (may not be applied to the user yet),
            // otherwise the user's current culture.
            $requested = $request ? $request->getParameter('sf_culture') : null;
            $culture = $requested ?: $user->getCulture();

            if (!$culture || in_array($culture, $enabled, true)) {
                return; // enabled (or unset) -> nothing to do
            }

            $default = sfConfig::get('default_culture');
            if (!$default || !in_array($default, $enabled, true)) {
                $default = in_array('en', $enabled, true) ? 'en' : reset($enabled);
            }

            $user->setCulture($default);
            if ($request) {
                $request->setParameter('sf_culture', $default);
            }
        } catch (\Throwable $e) {
            // never let the guard break the request
        }
    }

    /**
     * Enabled UI languages (the allow-list), read from the same source AtoM uses
     * to build app_i18n_languages: setting rows with scope 'i18n_languages'.
     * sfConfig('app_i18n_languages') is not reliably populated at
     * controller.change_action time, so query directly. Cached per request.
     */
    private static function enabledCultures(): array
    {
        static $cultures = null;
        if (null !== $cultures) {
            return $cultures;
        }
        $cultures = [];
        try {
            // Prefer the runtime config when available...
            $cfg = sfConfig::get('app_i18n_languages');
            if (is_array($cfg) && !empty($cfg)) {
                $cultures = array_values($cfg);
                return $cultures;
            }
            // ...otherwise read the enabled-languages settings directly.
            $rows = QubitPdo::fetchAll("SELECT name FROM setting WHERE scope = 'i18n_languages'");
            foreach ($rows as $row) {
                if (!empty($row->name)) {
                    $cultures[] = $row->name;
                }
            }
        } catch (\Throwable $e) {
            $cultures = [];
        }
        return $cultures;
    }

    /**
     * Register PSR-4 autoloader for plugin classes
     */
    protected function registerAutoloader()
    {
        spl_autoload_register(function ($class) {
            // AHG background jobs (lib/job): plain class names, because Gearman
            // abilities are class names. Not in Symfony's cached autoload map.
            if (in_array($class, ['ahgFindingAidJob', 'ahgInformationObjectCsvExportJob'], true)) {
                $filePath = __DIR__.'/../lib/job/'.$class.'.class.php';
                if (file_exists($filePath)) {
                    require_once $filePath;

                    return true;
                }
            }

            // Handle AhgCore namespace
            if (strpos($class, 'AhgCore\\') === 0) {
                $relativePath = str_replace('AhgCore\\', '', $class);
                $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, $relativePath);
                $filePath = __DIR__ . '/../lib/' . $relativePath . '.php';

                if (file_exists($filePath)) {
                    require_once $filePath;
                    return true;
                }
            }

            // Handle ahgCorePlugin namespace (used by dependent plugins)
            if (strpos($class, 'ahgCorePlugin\\') === 0) {
                $relativePath = str_replace('ahgCorePlugin\\', '', $class);
                $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, $relativePath);
                $filePath = __DIR__ . '/../lib/' . $relativePath . '.php';

                if (file_exists($filePath)) {
                    require_once $filePath;
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * Get plugin root path
     */
    public static function getPluginPath(): string
    {
        return dirname(__DIR__);
    }

    /**
     * Get lib path
     */
    public static function getLibPath(): string
    {
        return dirname(__DIR__) . '/lib';
    }

    /**
     * Get web assets path
     */
    public static function getWebPath(): string
    {
        return dirname(__DIR__) . '/web';
    }

    /**
     * Drop submitted resource-URL values that do not resolve to a record.
     *
     * Base AtoM repeatedly does this when processing a form field:
     *
     *   $params = $this->context->routing->parse(Qubit::pathInfo($value));
     *   $resource = $params['_sf_route']->resource;   // null if nothing matches
     *   $value[$resource->id] = ...                   // fatal
     *
     * There are 53 of these across 13 modules in apps/qubit/modules - term (14),
     * informationobject (10), actor (6), user, repository, relation, object,
     * event, right, search, physicalobject, function and default. None checks the
     * result. Any submitted value that no longer resolves, whether because a term
     * was deleted, a slug changed, or the field was typed rather than selected,
     * takes the whole save down with an HTTP 500 and loses everything on the form.
     *
     * Found the hard way on 2026-08-06: accession, then repository, then actor,
     * each failing the same way within minutes of each other.
     *
     * apps/ is base AtoM and is never modified by this project, so the values are
     * removed before base sees them. Guarding it here rather than per plugin
     * because the defect is in thirteen modules and counting, and a per-module
     * fix would have to be written again for each one.
     *
     * SCOPE - deliberately narrow
     *
     * Only values shaped like an AtoM resource path are considered: a leading
     * slash, no whitespace, slug characters only. A website field holding
     * "https://example.com" does not match, and neither does ordinary prose. Of
     * those candidates, only ones whose slug is absent from the slug table are
     * dropped. Anything that resolves is passed through untouched, so a correctly
     * completed form behaves exactly as before.
     */
    /**
     * Form fields whose value is always a reference to another record.
     *
     * Base AtoM feeds each of these to routing->parse() and dereferences the
     * result without checking, so ANY value that does not resolve is fatal -
     * not just something shaped like a path. A donor name typed by hand rather
     * than picked from the autocomplete is the common case, and it is exactly
     * what a person doing this for the first time will do.
     *
     * Every one of these is a select or autocomplete bound to controlled
     * vocabulary, so a value that resolves to nothing carries no meaning that
     * could be preserved. Dropping it loses nothing that base would have kept:
     * base would have crashed and lost the entire form.
     */
    /**
     * Reference fields base reads from the QUERY STRING and dereferences blind.
     */
    protected const QUERY_RESOURCE_FIELDS = [
        'accession',                // accrual source on /accession/add
    ];

    /** Posted lists whose items are each a term reference (repository edit form, #257). */
    protected const LIST_RESOURCE_FIELDS = ['type', 'geographicSubregion', 'thematicArea'];

    /** Posted AHG sections the guard leaves alone (see filterResourceValues()). */
    protected const AHG_NAMESPACES = ['caais'];

    protected const RESOURCE_FIELDS = [
        'resource',                 // accession donor, relation targets
        'type', 'geographicSubregion', 'thematicArea',
        'descStatus', 'descDetail',
        'entityType', 'maintainingRepository',
        'placeAccessPoints', 'subjectAccessPoints', 'nameAccessPoints', 'genreAccessPoints',
        'levelOfDescription', 'repository', 'parent',
        'language', 'script', 'languageOfDescription', 'scriptOfDescription',
    ];

    public static function sanitisePostedResourceValues(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || empty($_POST)) {
            return;
        }

        $parameters = $_POST;

        foreach ($parameters as $key => $value) {
            if (in_array($key, ['module', 'action', '_sf_route'], true)) {
                continue;
            }

            $always = in_array($key, self::RESOURCE_FIELDS, true);
            // On settings pages 'type' is a plain value (treeview type: sidebar or fullWidth), not a
            // vocabulary reference: there it is only dropped when it looks like a resource path (#250).
            if ($always && 'type' === $key && self::isSettingsRequest()) {
                $always = false;
            }

            if (is_string($value)) {
                if ('' !== trim($value)
                    && ($always || self::isResourcePath($value))
                    && !self::slugResolves($value)
                ) {
                    unset($parameters[$key]);
                    self::noteDrop($key, $value);
                }

                continue;
            }

            if (!is_array($value)) {
                continue;
            }

            $kept = [];
            $changed = false;

            foreach ($value as $index => $item) {
                if (is_string($item)
                    && '' !== trim($item)
                    && ($always || self::isResourcePath($item))
                    && !self::slugResolves($item)
                ) {
                    $changed = true;
                    self::noteDrop($key, $item);

                    continue;
                }

                $kept[$index] = $item;
            }

            if ($changed) {
                $parameters[$key] = array_values($kept);
            }
        }

        $_POST = $parameters;
    }

    /**
     * Is this a POST to base AtoM's settings pages (/settings/...) or the AHG settings pages (/ahgSettings/...)?
     */
    protected static function isSettingsRequest(): bool
    {
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);

        return 1 === preg_match('#^(?:/index\.php)?/(?:settings|ahgSettings)(?:/|$)#', $path);
    }

    /**
     * Does this look like an AtoM resource URL rather than user prose?
     */
    protected static function isResourcePath(string $value): bool
    {
        $value = trim($value);

        if ('' === $value || '/' !== substr($value, 0, 1)) {
            return false;
        }

        return 1 === preg_match('#^/[A-Za-z0-9._~/\-]+$#', $value);
    }

    /**
     * Is the trailing path segment a slug that exists?
     */
    protected static function slugResolves(string $value): bool
    {
        $segments = array_values(array_filter(explode('/', parse_url(trim($value), PHP_URL_PATH) ?: ''), static function ($s) {
            return '' !== $s && 'index.php' !== $s;
        }));

        if ($segments === []) {
            return false;
        }

        $slug = (string) end($segments);

        $connection = self::slugConnection();

        if (null === $connection) {
            // If the check cannot run, keep the value: discarding something that
            // may be perfectly valid is worse than the crash we are avoiding.
            return true;
        }

        try {
            $statement = $connection->prepare('SELECT 1 FROM slug WHERE slug = ? LIMIT 1');
            $statement->execute([$slug]);

            return false !== $statement->fetchColumn();
        } catch (\Exception $e) {
            return true;
        }
    }

    /**
     * A connection usable during plugin configuration.
     *
     * Propel is not initialised this early - its database manager is set up well
     * after plugin configuration runs - so asking it for a connection here always
     * throws, the check fails open, and the guard silently does nothing. Reading
     * AtoM's own config and opening one connection avoids depending on
     * initialisation order. Held for the request, so this costs one connection.
     */
    protected static function slugConnection(): ?\PDO
    {
        static $connection = false;

        if (false !== $connection) {
            return $connection;
        }

        $connection = null;

        try {
            $configFile = dirname(__DIR__, 3).'/config/config.php';

            if (!file_exists($configFile)) {
                return null;
            }

            $config = require $configFile;
            $params = $config['all']['propel']['param'] ?? null;

            if (!is_array($params) || empty($params['dsn'])) {
                return null;
            }

            $dsn = $params['dsn'];

            if (false === strpos($dsn, 'host=')) {
                $dsn = preg_replace('/^mysql:/', 'mysql:host=localhost;', $dsn);
            }

            $connection = new \PDO(
                $dsn,
                $params['username'] ?? 'root',
                $params['password'] ?? '',
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 3]
            );
        } catch (\Exception $e) {
            $connection = null;
        }

        return $connection;
    }

    protected static function noteDrop(string $field, string $value): void
    {
        try {
            error_log(sprintf('ahgCore: dropped unresolvable resource value for "%s": %s', $field, $value));
        } catch (\Exception $e) {
        }
    }


    /**
     * Record an exception symfony is about to handle, with its stack trace.
     *
     * Deliberately returns nothing so the event stays unhandled and symfony's
     * error page renders exactly as before. This only observes.
     */
    public static function logThrownException($event)
    {
        try {
            $exception = $event->getSubject();

            if (!$exception instanceof \Throwable) {
                return;
            }

            if (!class_exists('AhgCore\\Services\\ErrorNotificationService', false)
                && !class_exists('AhgCore\\Services\\ErrorNotificationService')) {
                return;
            }

            // A 404 is not a server fault, and this listener sees a lot of them:
            // symfony raises sfError404Exception for a missing record, for an
            // unroutable URL, and - through refuseUnavailableFormat() - for a
            // format a module does not ship. Search engine crawlers probe all
            // three continuously (?sf_format=xml, ?template=eac, ;skos), and each
            // was recorded at error level against a fabricated HTTP 500, which
            // buries genuine faults under expected refusals.
            //
            // Skipped rather than downgraded, to match the policy the shutdown
            // handler already applies to the same responses:
            // ErrorNotificationService::logHttpErrorResponse() drops every 4xx as
            // not actionable. Downgrading would still write a row per crawler
            // probe and leave the two paths disagreeing about the same request.
            if ($exception instanceof \sfError404Exception) {
                return;
            }

            \AhgCore\Services\ErrorNotificationService::logToDatabase(
                'error',
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine(),
                $exception->getTraceAsString(),
                $exception,
                500
            );
        } catch (\Throwable $ignored) {
            // Logging must never become the failure it is trying to record.
        }
    }


    /**
     * Remove posted values that base AtoM would dereference into a fatal.
     *
     * THE TEST THAT MATTERS
     *
     * Base does exactly this, in 53 places across 13 modules:
     *
     *   $params = $this->context->routing->parse(Qubit::pathInfo($value));
     *   $resource = $params['_sf_route']->resource;   // never checked
     *
     * So the only question worth asking is whether routing->parse() yields a
     * resource. Asking anything else gives the wrong answer: an earlier version
     * of this guard checked whether the slug existed in the slug table, which
     * passed the donor "rock-art-research-institute" through as valid while
     * routing still resolved it to a route with a null resource, and the crash
     * continued unchanged. Same value, two tests, opposite verdicts.
     *
     * WHY HERE
     *
     * routing is not available during plugin configuration, and $_POST is not
     * what base reads. sfWebRequest::initialize() copies $_POST into its own
     * postParameters, and forms are bound with getPostParameters(); the
     * request.filter_parameters event only reaches the parameter holder, so
     * filtering it has no effect on form binding whatsoever. This runs at
     * controller.change_action - after routing, before the action executes and
     * binds the form - and edits postParameters directly.
     *
     * Only fields that are always record references are considered, so ordinary
     * text is never touched. A reference that resolves to nothing has no meaning
     * to preserve, and base's alternative is to lose the entire form.
     */
    public static function guardPostedResourceValues($event)
    {
        try {
            $context = sfContext::getInstance();
            $request = $context->getRequest();

            if (!$request instanceof sfWebRequest) {
                return;
            }

            // GET carries the same references. Base's accrual entry point is
            // /accession/add?accession=<url of the source accession>, and it feeds
            // that value straight into routing->parse()->resource without checking
            // - so a value that resolves to nothing is "isAccrual() on null" and a
            // 500 on the add form. The POST branch below cannot see it, because
            // there is no POST.
            self::guardQueryResourceValues($request, $context);

            if (!$request->isMethod('post')) {
                return;
            }

            $property = new ReflectionProperty('sfWebRequest', 'postParameters');
            $property->setAccessible(true);

            $post = $property->getValue($request);

            if (!is_array($post) || $post === []) {
                return;
            }

            $changed = false;
            $post = self::filterResourceValues($post, $context, $changed);

            if ($changed) {
                // Both stores, because base reads from both. Forms bind with
                // getPostParameters(), while the relation components read
                // $this->request['relatedDonor'], which comes from the parameter
                // holder. Updating only one leaves the other still carrying the
                // value that crashes.
                $property->setValue($request, $post);

                $holder = $request->getParameterHolder();

                foreach ($post as $key => $value) {
                    if (null !== $holder->get($key)) {
                        $holder->set($key, $value);
                    }
                }
            }
        } catch (Throwable $ignored) {
            // A guard that throws is worse than the crash it prevents.
        }
    }

    /**
     * Drop query-string references that base would dereference into a fatal.
     *
     * Deliberately narrower than the POST guard. RESOURCE_FIELDS are form fields;
     * applying that whole list to the query string would reach browse filters and
     * other places where a non-resolving value is ordinary and meaningful. Only
     * fields that base actually feeds to routing->parse() from GET belong here,
     * and there is one: the accrual source on the accession add form.
     */
    protected static function guardQueryResourceValues($request, $context): void
    {
        $holder = $request->getParameterHolder();

        foreach (self::QUERY_RESOURCE_FIELDS as $key) {
            $value = $holder->get($key);

            if (!is_string($value) || '' === trim($value)) {
                continue;
            }

            // A bare id is a primary key, not a route reference.
            if (ctype_digit(trim($value))) {
                continue;
            }

            if (self::routeResolves($context, $value)) {
                continue;
            }

            $holder->remove($key);
            self::noteDrop($key, $value);
        }
    }

    /**
     * Base AtoM's own resolution test, applied honestly.
     */
    protected static function routeResolves($context, string $value): bool
    {
        try {
            $params = $context->routing->parse(Qubit::pathInfo($value));

            return isset($params['_sf_route']) && null !== $params['_sf_route']->resource;
        } catch (Throwable $e) {
            return false;
        }
    }


    /**
     * Walk a posted structure and drop reference values that resolve to nothing.
     *
     * Recursive because the values are not at the top level. The relation
     * components post nested structures - relatedDonor[resource], or
     * relatedDonors[0][resource] once the dialog JavaScript has run - and a
     * guard that only inspected top-level keys silently did nothing while the
     * crash continued. That was this bug's fourth false start; the shape of the
     * data was the thing to check first.
     */
    protected static function filterResourceValues(array $input, $context, bool &$changed, ?string $listField = null): array
    {
        $output = [];

        foreach ($input as $key => $value) {
            // Items of a posted term list have numeric keys; they are checked under the list's own field
            // name, or an unknown value inside the list passed through to base and gave a 500 (#257). Only
            // the repository term lists base dereferences blind: language[] and script[] post plain codes.
            $field = (is_int($key) && in_array($listField, self::LIST_RESOURCE_FIELDS, true)) ? $listField : (string) $key;

            // AHG form sections that base never parses as routes. Their field
            // names can collide with RESOURCE_FIELDS - CAAIS posts a language
            // code as caais[languages][n][language] - and dropping those codes
            // protects nothing while silently losing what was entered.
            if (is_array($value) && in_array((string) $key, self::AHG_NAMESPACES, true)) {
                $output[$key] = $value;

                continue;
            }

            if (is_array($value)) {
                $output[$key] = self::filterResourceValues($value, $context, $changed, is_int($key) ? $listField : (string) $key);

                continue;
            }

            // A bare integer is a primary key, not a route reference, and must be
            // passed through untouched.
            //
            // The same field name carries both shapes. A note's "type" posts a
            // term id from a select, while a relation's "type" posts a resource
            // path. routeResolves() runs the value through Qubit::pathInfo(), which
            // an id can never satisfy, so every id-valued field in RESOURCE_FIELDS
            // was being dropped - silently, since dropping is the guard's normal
            // and quiet behaviour. Saving a repository lost its note types that
            // way: 120, 124 and 125 were discarded although all three are real
            // terms with slugs.
            $isIdentifier = is_string($value) && ctype_digit(trim($value));

            if (!is_string($value)
                || '' === trim($value)
                || $isIdentifier
                || !in_array($field, self::RESOURCE_FIELDS, true)
                || ('type' === $field && self::isSettingsRequest()) // plain value on settings pages (#250)
                || self::routeResolves($context, $value)
            ) {
                $output[$key] = $value;

                continue;
            }

            $changed = true;
            self::noteDrop($field, $value);
        }

        return $output;
    }


    /**
     * Is any module capable of rendering a description form installed?
     *
     * Checked by scanning enabled plugin paths for the module directory rather
     * than by asking the routing or the context, neither of which is usable this
     * early - routing.load_configuration fires before the context exists.
     *
     * The list is spelled out here instead of read from IoFormHelper::MODULE_MAP
     * because that class is in core's lib/ and is not guaranteed to be autoloaded
     * at configuration time; a fatal here would take down every route, not one.
     */
    private function hasStandardRenderer(): bool
    {
        static $has = null;

        if (null !== $has) {
            return $has;
        }

        $modules = [
            'ioManage',   // ISAD, the default
            'dcManage', 'radManage', 'modsManage', 'dacsManage', 'ricManage',
            'museum', 'library', 'gallery', 'dam',
        ];

        foreach ($this->configuration->getAllPluginPaths() as $path) {
            foreach ($modules as $module) {
                if (is_dir($path.'/modules/'.$module)) {
                    return $has = true;
                }
            }
        }

        return $has = false;
    }

    /**
     * Replace the permalink routes with ones that survive a missing renderer.
     *
     * Swapped in place under their existing names, carrying each route's own
     * pattern, defaults, requirements and options across, so only the class
     * changes: connect() assigns into $routes[$name], and PHP keeps an existing
     * key where it is. Order is what makes routing correct here - prepending a
     * second copy of '/:slug' would put a catch-all in front of every
     * single-segment plugin route registered before this listener runs, which
     * is how a static route once swallowed url generation site-wide.
     *
     * Generation is unaffected: the subclass inherits matchesParameters() and
     * generate() untouched, so a url_for() that reached the base route reaches
     * this one and produces the same URL.
     *
     * Only plain QubitMetadataRoute instances are swapped. A plugin that has
     * already registered a GLAM-aware subclass keeps it - by the time this
     * fires only the routing.yml routes exist anyway, since core loads before
     * the plugins that register their own.
     *
     * @param sfEvent $event
     */
    public function loadSafeMetadataRoutes($event)
    {
        // Never take the site down over this. Without the class the base
        // routes stay exactly as they are.
        if (!class_exists('AhgSafeMetadataRoute')) {
            return;
        }

        $routing = $event->getSubject();

        if (!method_exists($routing, 'getRoutes') || !method_exists($routing, 'connect')) {
            return;
        }

        foreach ($routing->getRoutes() as $name => $route) {
            if (!$route instanceof QubitMetadataRoute || $route instanceof AhgMetadataRoute) {
                continue;
            }

            if ($route instanceof AhgSafeMetadataRoute) {
                continue;
            }

            $routing->connect($name, new AhgSafeMetadataRoute(
                $route->getPattern(),
                $route->getDefaults(),
                $route->getRequirements(),
                $route->getOptions()
            ));
        }
    }

    /**
     * Routes for the shared edit-form endpoints.
     *
     * Names and URLs are deliberately identical to the ones
     * ahgInformationObjectManagePlugin used to register, so no template changed.
     * That plugin no longer registers them; registering them in both places
     * would be a duplicate route name.
     */
    public function loadIoFormRoutes($event)
    {
        $routing = $event->getSubject();

        $routes = [
            'io_actor_autocomplete' => ['/informationobject/actorAutocomplete', 'actorAutocomplete'],
            'io_repository_autocomplete' => ['/informationobject/repositoryAutocomplete', 'repositoryAutocomplete'],
            'io_term_autocomplete' => ['/informationobject/termAutocomplete', 'termAutocomplete'],
            'io_term_create' => ['/informationobject/termCreate', 'termCreate'],
            'io_generate_identifier' => ['/informationobject/generateIdentifierJson', 'generateIdentifier'],
        ];

        // The add and edit forms are only ours to claim if something can actually
        // render them.
        //
        // ahgIoForm does not draw a form itself; it detects the record's standard
        // and forwards to the module that owns it - ioManage for ISAD, dcManage for
        // Dublin Core, and so on - each of which lives in a separate plugin. Taking
        // these two routes unconditionally meant that on an install without any of
        // those plugins, core intercepted base AtoM's perfectly good edit form and
        // replied "This descriptive standard is not available". Installing an
        // unrelated plugin such as Provenance took away description editing.
        //
        // So when no renderer is present, leave the routes alone and let base AtoM
        // serve them. The guard in ahgIoForm::executeEdit stays as a backstop for
        // the case where a renderer exists but fails partway.
        if ($this->hasStandardRenderer()) {
            $routes['io_add_override'] = ['/informationobject/add', 'edit'];

            $routing->prependRoute('io_edit_override', new sfRoute(
                '/informationobject/:slug/edit',
                ['module' => 'ahgIoForm', 'action' => 'edit']
            ));
        }

        foreach ($routes as $name => $route) {
            // Prepended: '/informationobject/:slug' would otherwise match these
            // paths as a slug, find no record, and 404 - the same collision that
            // hid /repository/autocomplete.
            $routing->prependRoute($name, new sfRoute(
                $route[0],
                ['module' => 'ahgIoForm', 'action' => $route[1]]
            ));
        }
    }

}
