<?php
use AtomExtensions\Services\LevelOfDescriptionService;
use AtomExtensions\Services\SettingService;
use AtomExtensions\Services\CacheService;
use AtomFramework\Http\Controllers\AhgEditController;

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

class SettingsInventoryAction extends AhgEditController
{
    // Arrays not allowed in class constants
    public static $NAMES = [
        'levels',
    ];

    public function execute($request)
    {
        parent::execute($request);

        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters());

            if ($this->form->isValid()) {
                $this->processForm();

                CacheService::getInstance()->removePattern('settings:i18n:*'); if (class_exists('QubitCache')) { \QubitCache::getInstance()->removePattern('settings:i18n:*'); } // base settings cache (#251)

                $notice = sfContext::getInstance()->i18n->__('Inventory settings saved.');
                $this->getUser()->setFlash('notice', $notice);

                $this->redirect(['module' => 'ahgSettings', 'action' => 'inventory']);
            }
        }
    }

    protected function earlyExecute()
    {
        $this->settingLevels = SettingService::getByName('inventory_levels');
        if (null === $this->settingLevels) {
            $this->settingLevels = new QubitSetting();
            $this->settingLevels->name = 'inventory_levels';
        }
    }

    protected function addField($name)
    {
        switch ($name) {
            case 'levels':
                $value = unserialize(
                    $this->settingLevels->getValue(['sourceCulture' => true]),
                    ['allowed_classes' => false]
                );

                if (false !== $value) {
                    foreach ($value as $key => $item) {
                        if (!term_exists($item)) {
                            $this->unknownValueDetected = true;
                            unset($value[$key]);
                        }
                    }

                    $this->form->setDefault('levels', $value);
                }

                $this->form->setValidator('levels', new sfValidatorPass());

                $choices = [];
                foreach (LevelOfDescriptionService::getAll() as $item) {
                    $choices[$item->id] = $item->name;
                }

                $size = count($choices);
                if (0 === $size) {
                    $size = 4;
                }

                $this->form->setWidget(
                    'levels',
                    new sfWidgetFormSelect(
                        ['choices' => $choices, 'multiple' => true],
                        ['size' => $size]
                    )
                );

                break;
        }
    }

    protected function processField($field)
    {
        switch ($field->getName()) {
            case 'levels':
                // A multi-select returns a bare string when exactly one option is
                // chosen, and saveSerialized() is typed to array - so picking a
                // single inventory level was a TypeError that lost the whole save.
                // ?? only covers null, which is why the guard that was here missed it.
                $levels = $this->form->getValue('levels');
                $levels = (null === $levels || '' === $levels) ? [] : (array) $levels;

                \AtomFramework\Services\Write\WriteServiceFactory::settings()
                    ->saveSerialized('inventory_levels', $levels);

                break;
        }
    }
}
