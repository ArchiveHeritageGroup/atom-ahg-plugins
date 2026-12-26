<?php

declare(strict_types=1);

namespace AhgMandate\Listeners;

/**
 * Adds a "Mandates" panel to an authority record page (#261): the mandates
 * linked to the agent, with dates, and - for editors - each mention in the
 * agent's ISAAR "Mandates/sources of authority" text with a button that turns
 * it into a link. The ISAAR text itself stays where base AtoM shows it.
 *
 * Nothing renders display panels on the actor page, so this follows
 * ahgSiteRecordPlugin's SiteRecordPanelInjector: response.filter_content, a
 * marker so it is never added twice, and failing soft.
 */
class MandatePanelInjector
{
    private const VIEW_MODULES = ['actor', 'sfIsaarPlugin'];
    private const MARKER = 'ahg-agent-mandates-panel';

    private static bool $injected = false;

    public static function filter(\sfEvent $event, $content)
    {
        try {
            return (new self())->inject($event, $content);
        } catch (\Throwable $e) {
            return $content;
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

        $user = $context->getUser();
        $canEdit = $user->isAuthenticated() && $user->hasCredential(['editor', 'administrator'], false);
        $svc = new \AhgMandate\Services\MandateService($user->getCulture() ?: 'en');
        $links = $svc->linksForTarget((int) $resource->id);
        $mentions = $canEdit ? array_values(array_filter($svc->mentions((int) $resource->id), fn ($m) => !$m['linked'])) : [];
        if (!$links && !$canEdit) {
            return $content;
        }

        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $t = static fn ($s, $a = []) => function_exists('__') ? __($s, $a) : strtr($s, $a);
        $ctrl = $context->getController();
        $items = '';
        foreach ($links as $l) {
            $dates = trim(($l->start_date ?: '').($l->end_date ? ' - '.$l->end_date : ''));
            $items .= '<li><a href="'.$esc($ctrl->genUrl('@mandate_view?id='.(int) $l->mandate_id)).'">'.$esc($l->title).'</a>'
                .($l->identifier ? ' <span class="text-muted">'.$esc($l->identifier).'</span>' : '')
                .($dates ? ' <span class="text-muted">('.$esc($dates).')</span>' : '').'</li>';
        }
        $html = '<section class="'.self::MARKER.' border-bottom" id="agentMandatesArea">'
            .'<h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary">'.$esc($t('Mandates (linked)')).'</h2>'
            .'<div class="p-3">'
            .($items ? '<ul class="list-unstyled mb-2">'.$items.'</ul>' : '<p class="text-muted mb-2">'.$esc($t('No mandates linked yet.')).'</p>');
        if ($canEdit) {
            $base = $ctrl->genUrl('@mandate_link');
            foreach ($mentions as $m) {
                $html .= '<div class="small mb-1">'.$esc($t('From the mandate text')).': <em>'.$esc($m['text']).'</em> '
                    .'<a class="btn btn-sm atom-btn-outline-light" href="'.$esc($base.'?object_id='.(int) $resource->id.'&mention='.rawurlencode($m['text'])).'">'
                    .$esc($t('Make this a link')).'</a></div>';
            }
            $html .= '<a class="btn btn-sm atom-btn-outline-light mt-2" href="'.$esc($base.'?object_id='.(int) $resource->id).'">'.$esc($t('Link a mandate')).'</a>';
        }
        $html .= '</div></section>';

        self::$injected = true;
        $pos = strripos((string) $content, '</section>');

        return false === $pos ? $content.$html : substr($content, 0, $pos + 10).$html.substr($content, $pos + 10);
    }
}
