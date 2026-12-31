<?php

namespace AhgReparative\Listeners;

/**
 * Shows a reviewer's public context note on the description page, under the
 * heading. The page has already passed AtoM's own access checks; the note adds
 * nothing about any other record.
 */
class ContentNoteInjector
{
    /** /{slug} is served by the module of the record's descriptive standard. */
    private const VIEW_MODULES = ['informationobject', 'sfIsadPlugin', 'sfRadPlugin', 'sfDcPlugin', 'sfModsPlugin', 'sfDacsPlugin'];

    private static bool $done = false;

    public static function filter(\sfEvent $event, $content)
    {
        try {
            if (self::$done || !is_string($content) || false !== strpos($content, 'ahg-reparative-note')) {
                return $content;
            }
            $context = \sfContext::getInstance();
            if (!in_array($context->getModuleName(), self::VIEW_MODULES, true) || 'index' !== $context->getActionName()
                || !$context->getRequest()->isMethod('get')
                || false === stripos((string) $event->getSubject()->getContentType(), 'html')) {
                return $content;
            }
            $resource = $context->getActionStack()->getLastEntry()->getActionInstance()->resource ?? null;
            if (!$resource instanceof \QubitInformationObject) {
                return $content;
            }

            $notes = (new \AhgReparative\Services\ReparativeService())->publicNotes((int) $resource->id);
            if ([] === $notes) {
                return $content;
            }
            self::$done = true;

            $html = '<div class="alert alert-info ahg-reparative-note" role="note"><strong>'
                .htmlspecialchars(\sfContext::getInstance()->getI18N()->__('Context note'), ENT_QUOTES, 'UTF-8').'</strong>';
            foreach ($notes as $note) {
                $html .= '<p class="mb-0">'.nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8')).'</p>';
            }
            $html .= '</div>';

            // After the first page heading; if the theme has none, leave the page alone.
            $pos = stripos($content, '</h1>');

            return false === $pos ? $content : substr_replace($content, '</h1>'.$html, $pos, 5);
        } catch (\Throwable $e) {
            return $content;
        }
    }
}
