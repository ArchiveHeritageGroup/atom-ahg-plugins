<?php

/**
 * The master file input, plus the kind of change and a note when master file
 * versions are kept (ahgVersionControlPlugin listens for the replacement).
 *
 * Drawn by the widget itself so the theme's digital object edit template, which
 * renders the file field by name, needs no change. The two extra fields are read
 * from the request by the edit action.
 */
class ahgVersionedFileWidget extends sfWidgetFormInputFile
{
    public function render($name, $value = null, $attributes = [], $errors = [])
    {
        $html = parent::render($name, $value, $attributes, $errors);
        // Offered only when a plugin keeps the outgoing file (ahgVersionControlPlugin listens).
        if (!sfContext::hasInstance() || !sfContext::getInstance()->getEventDispatcher()->hasListeners('ahg.digital_object.master_replacing')) {
            return $html;
        }
        $i18n = sfContext::getInstance()->getI18N();
        $esc = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        return $html
            .'<div class="form-text">'.$esc($i18n->__('Select a new file to replace the existing master. The current file is kept as a version.')).'</div>'
            .'<div class="row g-2 mt-1">'
            .'<div class="col-md-4"><select name="version_type" class="form-select form-select-sm" aria-label="'.$esc($i18n->__('Kind of change')).'">'
            .'<option value="minor">'.$esc($i18n->__('Minor change (1.0 to 1.1)')).'</option>'
            .'<option value="major">'.$esc($i18n->__('Major change (1.x to 2.0)')).'</option>'
            .'</select></div>'
            .'<div class="col-md-8"><input type="text" name="version_note" class="form-control form-control-sm" maxlength="1000" placeholder="'.$esc($i18n->__('What changed (optional)')).'" aria-label="'.$esc($i18n->__('What changed')).'"></div>'
            .'</div>';
    }
}
