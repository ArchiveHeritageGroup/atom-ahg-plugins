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
 * OAI settings.
 *
 * @author     Peter Van Garderen <peter@artefactual.com>
 * @author     Jack Bates <jack@nottheoilrig.com>
 * @author     David Juhasz <david@artefactual.com>
 * @author     Damian Bauder <drbauder@ucalgary.ca>
 */
class SettingsOaiAction extends AhgController
{
    public function execute($request)
    {
        // Redirect to global settings form if the OAI plugin is not enabled
        if (!in_array('arOaiPlugin', unserialize($this->config('app_plugins'), ['allowed_classes' => false]) ?: [])) {
            $this->redirect('settings/global');
        }

        $this->oaiRepositoryForm = new SettingsOaiRepositoryForm();

        // Handle POST data (form submit)
        if ($request->isMethod('post')) {
            // Handle OAI Repository form submission
            if (null !== $request->oai_repository) {
                CacheService::getInstance()->removePattern('settings:i18n:*'); if (class_exists('QubitCache')) { \QubitCache::getInstance()->removePattern('settings:i18n:*'); } // base settings cache (#251)

                $this->oaiRepositoryForm->bind($request->oai_repository);
                if ($this->oaiRepositoryForm->isValid()) {
                    // Do update and redirect to avoid repeat submit wackiness
                    $this->updateOaiRepositorySettings($this->oaiRepositoryForm);

                    $this->getUser()->setFlash(
                        'notice',
                        $this->getContext()->i18n->__('OAI repository settings saved.')
                    );

                    $this->redirect('settings/oai');
                }
            }
        }

        $this->populateOaiRepositoryForm($this->oaiRepositoryForm);
    }

    /**
     * Populate the OAI Repository form with database values (non-localized).
     */
    protected function populateOaiRepositoryForm()
    {
        // Get OAI Repository settings
        $oaiAuthenticationEnabled = SettingService::getByName('oai_authentication_enabled');
        $oaiRepositoryCode = SettingService::getByName('oai_repository_code');
        $oaiAdminEmails = SettingService::getByName('oai_admin_emails');
        $oaiRepositoryIdentifier = QubitOai::getRepositoryIdentifier();
        $sampleOaiIdentifier = QubitOai::getOaiSampleIdentifier();
        $resumptionTokenLimit = SettingService::getByName('resumption_token_limit');
        $oaiAdditionalSetsEnabled = SettingService::getByName('oai_additional_sets_enabled');

        // Set defaults for global form
        $this->oaiRepositoryForm->setDefaults([
            'oai_authentication_enabled' => (isset($oaiAuthenticationEnabled)) ? intval($oaiAuthenticationEnabled->getValue(['sourceCulture' => true])) : 1,
            'oai_repository_code' => (isset($oaiRepositoryCode)) ? $oaiRepositoryCode->getValue(['sourceCulture' => true]) : null,
            'oai_repository_identifier' => $oaiRepositoryIdentifier,
            'oai_admin_emails' => (isset($oaiAdminEmails)) ? $oaiAdminEmails->getValue(['sourceCulture' => true]) : null,
            'sample_oai_identifier' => $sampleOaiIdentifier,
            'resumption_token_limit' => (isset($resumptionTokenLimit)) ? $resumptionTokenLimit->getValue(['sourceCulture' => true]) : null,
            'oai_additional_sets_enabled' => (isset($oaiAdditionalSetsEnabled)) ? intval($oaiAdditionalSetsEnabled->getValue(['sourceCulture' => true])) : 0,
        ]);
    }

    /**
     * Update the OAI Repository settings in database (non-localized).
     */
    protected function updateOaiRepositorySettings()
    {
        $thisForm = $this->oaiRepositoryForm;
        $ws = \AtomFramework\Services\Write\WriteServiceFactory::settings();

        // OAI API authentication enabled radio button
        $ws->save('oai_authentication_enabled', $thisForm->getValue('oai_authentication_enabled'));

        // OAI repository code
        $ws->save('oai_repository_code', $thisForm->getValue('oai_repository_code'));

        // OAI admin emails
        $ws->save('oai_admin_emails', $thisForm->getValue('oai_admin_emails'));

        // Resumption token limit
        $resumptionTokenLimit = $thisForm->getValue('resumption_token_limit');
        if (intval($resumptionTokenLimit) && $resumptionTokenLimit > 0) {
            $ws->save('resumption_token_limit', $resumptionTokenLimit);
        }

        // OAI additional sets enabled radio button
        $ws->save('oai_additional_sets_enabled', $thisForm->getValue('oai_additional_sets_enabled'));

        return $this;
    }
}
