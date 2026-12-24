<?php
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

class SettingsLdapAction extends AhgEditController
{
    // Arrays not allowed in class constants
    public static $NAMES = [
        'ldap_enabled',
        'ldapHost',
        'ldapPort',
        'ldapBaseDn',
        'ldapBindAttribute',
    ];

    public function execute($request)
    {
        parent::execute($request);

        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters());

            if ($this->form->isValid()) {
                $this->processForm();

                CacheService::getInstance()->removePattern('settings:i18n:*'); if (class_exists('QubitCache')) { \QubitCache::getInstance()->removePattern('settings:i18n:*'); } // base settings cache (#251)

                $this->redirect(['module' => 'ahgSettings', 'action' => 'ldap']);
            }
        }
    }

    protected function addField($name)
    {
        switch ($name) {
            case 'ldap_enabled':
                $setting = SettingService::getByName('ldap_enabled');
                $this->ldap_enabled = $setting;
                $default = $setting ? (bool) (int) $setting->getValue(['sourceCulture' => true]) : false;

                $this->form->setDefault($name, $default);
                $this->form->setValidator($name, new sfValidatorBoolean());
                $this->form->setWidget($name, new sfWidgetFormInputCheckbox());

                break;

            case 'ldapHost':
            case 'ldapPort':
            case 'ldapBaseDn':
            case 'ldapBindAttribute':
                // Determine and set field default value
                if (null !== $this->{$name} = SettingService::getByName($name)) {
                    $default = $this->{$name}->getValue(['sourceCulture' => true]);
                } else {
                    $defaults = [
                        'ldapPort' => '389',
                        'ldapBindAttribute' => 'uid',
                    ];

                    $default = (isset($defaults[$name])) ? $defaults[$name] : '';
                }

                $this->form->setDefault($name, $default);

                // Set validator and widget
                $validator = ('ldapPort' == $name) ? new sfValidatorInteger(['min' => 1, 'max' => 65535]) : new sfValidatorPass();
                $this->form->setValidator($name, $validator);
                $this->form->setWidget($name, new sfWidgetFormInput());

                break;
        }
    }

    protected function processField($field)
    {
        switch ($name = $field->getName()) {
            case 'ldap_enabled':
                \AtomFramework\Services\Write\WriteServiceFactory::settings()
                    ->save($name, $field->getValue() ? '1' : '0', 'ldap');

                break;

            case 'ldapHost':
            case 'ldapPort':
            case 'ldapBaseDn':
            case 'ldapBindAttribute':
                \AtomFramework\Services\Write\WriteServiceFactory::settings()
                    ->save($name, $field->getValue(), 'ldap');

                break;
        }
    }
}
