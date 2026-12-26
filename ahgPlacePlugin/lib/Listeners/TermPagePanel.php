<?php

namespace AhgPlacePlugin\Listeners;

/**
 * Adds the "Names, authority and position" section to a place's page.
 *
 * The place page is drawn by the theme (/<slug>) or by ahgTermTaxonomyPlugin
 * (/term/<slug>), both locked, so the section is added to the finished page
 * here instead of in either template. It goes in front of the record results
 * heading that follows the term's elements area.
 *
 * ponytail: anchored on markup (the first <h1 after id="content"); if a theme
 * changes that, the section falls back to the top of the content block.
 */
class TermPagePanel
{
    private static bool $done = false;

    public static function filter(\sfEvent $event, $content)
    {
        try {
            return self::inject($event, (string) $content);
        } catch (\Throwable $e) {
            error_log('ahgPlacePlugin term panel: '.$e->getMessage());

            return $content;
        }
    }

    private static function inject(\sfEvent $event, string $content): string
    {
        if (self::$done || false !== strpos($content, 'id="ahg-place-h"') || false === stripos($content, '</html>')) {
            return $content;
        }
        $context = \sfContext::getInstance();
        if (!in_array($context->getModuleName(), ['term', 'termTaxonomy'], true) || 'index' !== $context->getActionName()
            || !$context->getRequest()->isMethod('get')) {
            return $content;
        }
        $resource = $context->getActionStack()->getLastEntry()->getActionInstance()->resource ?? null;
        if (!$resource instanceof \QubitTerm) {
            return $content;
        }

        ob_start();
        (static function ($resource) {
            include __DIR__.'/../../templates/display/_term_place.php';
        })($resource);
        $html = (string) ob_get_clean();
        if ('' === trim($html)) {
            return $content;
        }
        self::$done = true;

        $start = strpos($content, 'id="content"');
        if (false === $start) {
            return $content;
        }
        $h1 = stripos($content, '<h1', $start);
        if (false !== $h1) {
            return substr($content, 0, $h1).$html.substr($content, $h1);
        }
        $open = strpos($content, '>', $start) + 1;

        return substr($content, 0, $open).$html.substr($content, $open);
    }
}
