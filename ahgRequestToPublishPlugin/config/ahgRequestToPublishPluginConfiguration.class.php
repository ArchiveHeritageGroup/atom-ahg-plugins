<?php
/**
 * ahgRequestToPublishPlugin Configuration
 *
 * @package    AtoM
 * @subpackage ahgRequestToPublishPlugin
 * @author     The Archive and Heritage Group
 */
class ahgRequestToPublishPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Manage publication requests for archival images';
    public static $version = '1.0.0';

    public function initialize()
    {
        // Menu entry for the plugin's overview page. The plugin mostly works inside
        // record pages; this makes its own page reachable on any theme (catalog #292).
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'publication_requests', [
                'url' => '/index.php/requesttopublish/browse',
                'label' => 'Publication requests',
                'credentials' => ['administrator'],
                'section' => 'Used inside records',
                'weight' => 80,
            ]);
        }

        // Enable modules
        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'requestToPublish';
        $enabledModules[] = 'requesttopublish';
        $enabledModules[] = 'informationobject'; // For editRequestToPublish action
        sfConfig::set('sf_enabled_modules', $enabledModules);

        $this->dispatcher->connect('routing.load_configuration', [$this, 'loadRoutes']);

        // Sent by every form that creates requests: this plugin's own and the cart's
        $this->dispatcher->connect('publish_request.submitted', static function (sfEvent $event) {
            require_once __DIR__.'/../lib/Services/PublishRequestMailer.php';
            \ahgRequestToPublishPlugin\Services\PublishRequestMailer::onSubmitted($event);
        });
        $this->dispatcher->connect('email_settings.load', static function () {
            require_once __DIR__.'/../lib/Services/PublishRequestMailer.php';
            \ahgRequestToPublishPlugin\Services\PublishRequestMailer::addSetting();
        });
    }

    public function loadRoutes(sfEvent $event)
    {
        $router = new \AtomFramework\Routing\RouteLoader('requestToPublish');

        // IMPORTANT: Order matters! Generic slug route first, specific routes last
        // (prepend adds to front, so last prepended = first matched)

        // Generic slug route (prepend first = matched last)
        // :slug here is a REQUEST slug, not a description slug.
        //
        // browseSuccess.php links each row to action 'edit' with $item->slug -
        // the request's own slug - so this is how staff open a request from the
        // queue. Passing a description slug returns 404, which is correct: a
        // description is not a request. (The form for raising a NEW request
        // against a description is /requestToPublish/submit/:slug below.)
        //
        // Do not repoint this at 'submit' to make a description slug resolve -
        // that was tried on 2026-08-17 and broke opening a request from browse.
        $router->any('requesttopublish_edit', '/requesttopublish/:slug', 'edit');

        // Delete route (more specific, prepend second)
        $router->any('requesttopublish_delete', '/requesttopublish/delete/:slug', 'delete');

        // Submit route for public form
        $router->any('requesttopublish_submit', '/requestToPublish/submit/:slug', 'submit');

        // Admin browse route (most specific, prepend last = matched first)
        $router->any('requesttopublish_browse', '/requesttopublish/browse', 'browse');

        // Default route: /requesttopublish and /requesttopublish/ → browse
        $router->any('requesttopublish_index', '/requesttopublish', 'browse');
        $router->any('requesttopublish_index_slash', '/requesttopublish/', 'browse');

        // Workflow routes - added LAST so they match BEFORE the generic
        // /requesttopublish/:slug route (the loader prepends).
        $router->any('requesttopublish_receipt_form', '/requesttopublish/receipt', 'receipt');
        $router->any('requesttopublish_receipt', '/requesttopublish/receipt/:token', 'receipt', ['token' => '[a-f0-9]+']);
        $router->any('requesttopublish_inbox', '/requesttopublish/inbox', 'inbox');
        $router->any('requesttopublish_review', '/requesttopublish/review/:id', 'review', ['id' => '\d+']);

        $router->register($event->getSubject());
    }
}
