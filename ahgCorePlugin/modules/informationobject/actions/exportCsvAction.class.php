<?php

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

class InformationObjectExportCsvAction extends sfAction
{
    // Export CSV representation of descriptions occurring in search/browse results
    public function execute($request)
    {
        if ($this->context->user->isAuthenticated()) {
            // To keep the top level descriptions filter an agg in sync
            // the autocomplete value is converted to the resource id
            // before the agg filters are added to the query
            $getParameters = $request->getGetParameters();
            if (isset($getParameters['collection']) && !ctype_digit($getParameters['collection'])) {
                $params = sfContext::getInstance()->routing->parse(Qubit::pathInfo($getParameters['collection']));
                $collection = $params['_sf_route']->resource;

                unset($getParameters['collection']);

                if ($collection instanceof QubitInformationObject) {
                    $getParameters['collection'] = $collection->id;
                }
            }

            // Add first criterion to the search box if it's over any field
            if (1 !== preg_match('/^[\s\t\r\n]*$/', $request->sq0) && !isset($request->sf0)) {
                $getParameters['query'] = $request->sq0;
            }

            // And search box query as the first criterion
            if (1 !== preg_match('/^[\s\t\r\n]*$/', $request->query)) {
                $getParameters['sq0'] = $request->query;
            }

            // These belong to the clipboard export; from an address they would replace the search.
            unset($getParameters['fromClipboard'], $getParameters['slugs']);

            // Do not add descendants in search results. "public" leaves out the drafts, for
            // everyone who may not see all of them.
            $seesDrafts = \AhgCore\Services\DraftAccess::seesAll();
            $options = [
                'params' => $getParameters,
                'current-level-only' => true,
                'public' => !$seesDrafts,
            ];

            // Only the AHG job leaves drafts out of a search export, so no falling back to
            // AtoM's own job for someone who may not see them.
            try {
                QubitJob::runJob('ahgInformationObjectCsvExportJob', $options);
            } catch (\Throwable $e) {
                if (!$seesDrafts) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    $this->getUser()->setFlash('error', $this->context->i18n->__('The export could not be started. Ask your administrator to restart the job worker.'));
                    $this->redirect(['module' => 'informationobject', 'action' => 'browse']);
                }
                QubitJob::runJob('arInformationObjectCsvExportJob', $options);
            }

            // Let user know export has started
            sfContext::getInstance()->getConfiguration()->loadHelpers(['Url']);
            $jobManageUrl = url_for(['module' => 'jobs', 'action' => 'browse']);
            $message = '<strong>Export of descriptions initiated.</strong> Check <a class="alert-link" href="'.$jobManageUrl.'">job management</a> page to download the results when it has completed.';
            $this->getUser()->setFlash('notice', $message);
        }

        // If referer URL is valid, redirect to it... otherwise, redirect to the information objects browse page)
        if (true === filter_var($request->getHttpHeader('referer'), FILTER_VALIDATE_URL)) {
            $this->redirect($request->getHttpHeader('referer'));
        } else {
            $this->redirect($this->context->routing->generate(null, [null, 'module' => 'informationobject', 'action' => 'browse']));
        }
    }
}
