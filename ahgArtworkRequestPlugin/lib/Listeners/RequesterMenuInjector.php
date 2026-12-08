<?php

declare(strict_types=1);

namespace AhgArtworkRequest\Listeners;

/**
 * Puts "My artwork requests" and "Request an artwork" in the signed-in user's
 * menu.
 *
 * Any signed-in user may ask for a work (the request and index actions are
 * is_secure with no credential), but the only menu entry was the review queue
 * under Manage, which is staff only. A requester had to be sent the URL. The
 * user menu is the right home. Entries are added only for a signed-in user: some
 * themes give the visitors' log-in dropdown the same "user-menu" label.
 *
 * Same pattern as ahgBackupPlugin's MenuInjector: contributed at runtime, so the
 * entries exist only while this plugin is enabled.
 */
class RequesterMenuInjector
{
    private const ANCHOR = 'aria-labelledby="user-menu"';

    /** response.filter_content can fire more than once per request. */
    private static bool $injected = false;

    public static function filter(\sfEvent $event, $content)
    {
        try {
            return (new self())->inject($event, $content);
        } catch (\Throwable $e) {
            // A menu entry is an enhancement. It must never take a page down.
            return $content;
        }
    }

    private function inject(\sfEvent $event, $content)
    {
        $response = $event->getSubject();

        if (self::$injected || !$response instanceof \sfWebResponse
            || false === stripos((string) $response->getContentType(), 'text/html')) {
            return $content;
        }

        // Some themes label the visitors' log-in dropdown "user-menu" too, so the
        // anchor alone does not prove anyone is signed in.
        if (!\sfContext::hasInstance() || !\sfContext::getInstance()->getUser()->isAuthenticated()) {
            return $content;
        }

        $content = (string) $content;

        if (false !== strpos($content, 'node_artworkRequestMine')) {
            return $content;
        }

        $at = stripos($content, self::ANCHOR);
        if (false === $at) {
            return $content;   // not signed in: no user menu on this page
        }

        $open = strpos($content, '>', $at);
        $close = false === $open ? false : stripos($content, '</ul>', $open);
        if (false === $close) {
            return $content;
        }

        // After the profile entries: before the first divider in this menu or
        // before Log out, whichever comes first, else at the end of the menu.
        // (The AHG theme's menu has dividers; AtoM's own is profile + Log out.)
        $insertAt = $close;
        $beforeLogout = false;
        $hr = stripos($content, '<li><hr class="dropdown-divider"', $open);
        if (false !== $hr && $hr < $insertAt) {
            $insertAt = $hr;
        }
        $logout = stripos($content, 'user/logout', $open);
        if (false !== $logout && $logout < $insertAt) {
            $li = strripos(substr($content, 0, $logout), '<li');
            if (false !== $li && $li > $open) {
                $insertAt = $li;
                $beforeLogout = true;
            }
        }

        self::$injected = true;

        \sfContext::getInstance()->getConfiguration()->loadHelpers(['Url', 'I18N']);

        $item = static function (string $id, string $href, string $icon, string $label): string {
            return '<li id="'.$id.'"><a class="dropdown-item" href="'.htmlspecialchars($href, ENT_QUOTES).'">'
                .'<i class="fas '.$icon.' me-2" aria-hidden="true"></i>'.htmlspecialchars($label, ENT_QUOTES).'</a></li>';
        };

        $html = '<li><hr class="dropdown-divider"></li>'
            .'<li><span class="dropdown-header"><i class="fas fa-palette me-1" aria-hidden="true"></i>'.htmlspecialchars(__('Artwork requests'), ENT_QUOTES).'</span></li>'
            .$item('node_artworkRequestMine', url_for(['module' => 'artworkRequest', 'action' => 'index']), 'fa-list', __('My artwork requests'))
            .$item('node_artworkRequestNew', url_for(['module' => 'artworkRequest', 'action' => 'request']), 'fa-plus', __('Request an artwork'))
            .($beforeLogout ? '<li><hr class="dropdown-divider"></li>' : '');

        return substr_replace($content, $html, $insertAt, 0);
    }
}
