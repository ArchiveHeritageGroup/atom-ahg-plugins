<?php

declare(strict_types=1);

namespace AhgFunctionManage\Listeners;

/**
 * Adds a "Functions" panel, with the dates of each link, to an authority
 * record page (#258).
 *
 * The page already lists related functions by name (base AtoM); what it lacks
 * is when the agent performed each one. Nothing renders extension.json
 * display panels on the actor page (the theme does so only on description
 * pages), so - like ahgSiteRecordPlugin's SiteRecordPanelInjector - the plugin
 * adds its panel through response.filter_content, and stands down if the panel
 * is already in the page.
 */
class FunctionPanelInjector
{
    private const VIEW_MODULES = ['actor', 'sfIsaarPlugin'];
    private const MARKER = 'ahg-agent-functions-panel';

    private static bool $injected = false;

    public static function filter(\sfEvent $event, $content)
    {
        try {
            return (new self())->inject($event, $content);
        } catch (\Throwable $e) {
            return $content;   // an enhancement must never take a page down
        }
    }

    private function inject(\sfEvent $event, $content)
    {
        if (self::$injected || false !== stripos((string) $content, self::MARKER)) {
            return $content;
        }
        $response = $event->getSubject();
        if (!$response || !method_exists($response, 'getContentType')
            || false === stripos((string) $response->getContentType(), 'html')
            || 'GET' !== ($_SERVER['REQUEST_METHOD'] ?? 'GET')) {
            return $content;
        }
        $context = \sfContext::getInstance();
        if (!in_array($context->getModuleName(), self::VIEW_MODULES, true) || 'index' !== $context->getActionName()) {
            return $content;
        }
        $resource = $context->getActionStack()->getLastEntry()->getActionInstance()->resource ?? null;
        if (!$resource || !isset($resource->id)) {
            return $content;
        }

        $culture = $context->getUser()->getCulture() ?: 'en';
        $rows = (new \AhgFunctionManage\Services\FunctionContextService($culture))->functionsForActor((int) $resource->id);
        if (!$rows) {
            return $content;
        }

        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $items = '';
        foreach ($rows as $r) {
            $name = $esc($r->name ?: 'Untitled');
            if ($r->slug) {
                try {
                    $href = \sfContext::getInstance()->getController()->genUrl('@function_view_override?slug='.$r->slug);
                } catch (\Throwable $e) {
                    $href = \sfContext::getInstance()->getController()->genUrl(['module' => 'function', 'slug' => $r->slug]);
                }
                $name = '<a href="'.$esc($href).'">'.$name.'</a>';
            }
            $dates = $r->date_text ?: trim(($r->start_date ?: '').($r->end_date ? ' - '.$r->end_date : ''));
            $items .= '<li>'.$name.($dates ? ' <span class="text-muted">('.$esc($dates).')</span>' : '')
                .($r->description ? '<br><span class="small">'.$esc($r->description).'</span>' : '').'</li>';
        }
        $title = function_exists('__') ? __('Functions performed') : 'Functions performed';
        $html = '<section class="'.self::MARKER.' border-bottom" id="agentFunctionsArea">'
            .'<h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary">'.$esc($title).'</h2>'
            .'<ul class="list-unstyled p-3 mb-0">'.$items.'</ul></section>';

        self::$injected = true;
        $pos = strripos((string) $content, '</section>');

        return false === $pos ? $content.$html : substr($content, 0, $pos + 10).$html.substr($content, $pos + 10);
    }
}
