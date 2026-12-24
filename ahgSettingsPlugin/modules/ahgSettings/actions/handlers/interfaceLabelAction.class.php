<?php

use AtomFramework\Http\Controllers\AhgController;
use AtomExtensions\Services\SettingService;
use AtomExtensions\Services\CacheService;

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

/**
 * Interface labels.
 *
 * @author     Peter Van Garderen <peter@artefactual.com>
 * @author     Jack Bates <jack@nottheoilrig.com>
 * @author     David Juhasz <david@artefactual.com>
 */
class SettingsInterfaceLabelAction extends AhgController
{
    public function execute($request)
    {
        $this->uiLabelForm = new SettingsGenericForm([], [
            'settings' => SettingService::getByScope('ui_label'),
            'scope' => 'ui_label',
            'fieldsRequired' => false,
        ]);

        // Handle POST data (form submit)
        if ($request->isMethod('post')) {
            CacheService::getInstance()->removePattern('settings:i18n:*'); if (class_exists('QubitCache')) { \QubitCache::getInstance()->removePattern('settings:i18n:*'); } // base settings cache (#251)

            if (null !== $this->context->getViewCacheManager()) {
                $this->context->getViewCacheManager()->remove('@sf_cache_partial?module=menu&action=_browseMenu&sf_cache_key=*');
                $this->context->getViewCacheManager()->remove('@sf_cache_partial?module=menu&action=_mainMenu&sf_cache_key=*');
            }

            // Handle UI label form submission
            if (null !== $request->ui_label) {
                $this->uiLabelForm->bind($request->ui_label);
                if ($this->uiLabelForm->isValid()) {
                    // Do update and redirect to avoid repeat submit wackiness
                    $this->updateUiLabelSettings($this->uiLabelForm);

                    $notice = $this->getContext()->i18n->__('User interface labels saved.');
                    $this->getUser()->setFlash('notice', $notice);

                    $this->redirect('settings/interfaceLabel');
                }
            }
        }

        $this->populateUiLabelForm($this->uiLabelForm);
    }

    /**
     * Populate the ui_label form with database values (localized).
     *
     * @param mixed $form
     */
    protected function populateUiLabelForm($form)
    {
        foreach ($form->getSettings() as $setting) {
            $form->setDefault($setting->getName(), $setting->getValue());
        }
    }

    /**
     * Update ui_label db values with form values (localized).
     *
     * @param mixed $form
     *
     * @return $this
     */
    protected function updateUiLabelSettings($form)
    {
        $ws = \AtomFramework\Services\Write\WriteServiceFactory::settings();
        $culture = $this->context->user->getCulture();

        foreach ($form->getSettings() as $setting) {
            if (null !== $value = $form->getValue($setting->getName())) {
                $ws->saveLocalized($setting->getName(), $value, $culture, $form->getScope());
            }
        }

        // Add a new ui_label
        if (null !== ($newName = $form->getValue('new_setting_name')) && strlen($newValue = $form->getValue('new_setting_value'))) {
            $ws->save($newName, $newValue, $form->getScope());
        }

        return $this;
    }
}
