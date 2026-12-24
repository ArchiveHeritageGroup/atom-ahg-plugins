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

/**
 * Action Handler for FullWidth TreeView.
 *
 * @author Andy Koch <koch.andy@gmail.com>
 */
class InformationObjectFullWidthTreeViewAction extends DefaultFullTreeViewAction
{
    /** @var int[] descriptions hidden from this user */
    private $hiddenIds = [];

    public function execute($request)
    {
        parent::execute($request);

        $this->resource = $this->getRoute()->resource;

        // Guard the class: the catch-all route /:slug/:module/:action resolves any
        // object's slug with no class check. isset($this->resource->parent) below is
        // NOT a safe probe - BaseObject::__isset throws Unknown record property for a
        // class without that column, so a slug for an accession, right, event,
        // relation, static page, physical object, user, deaccession or function
        // object 500s here. See CH-000066 and
        // docs/sessions/2026-09-18-informationobject-reports-slug-class-guard.md
        if (!$this->resource instanceof QubitInformationObject) {
            $this->forward404();
        }

        // Check that this isn't the root
        if (!isset($this->resource->parent)) {
            $this->forward404();
        }

        // A hidden record, or one under a hidden record, answers like a missing page.
        if ($this->isHiddenFromUser()) {
            $this->forward404();
        }

        // Check user authorization
        if (!QubitAcl::check($this->resource, 'read')) {
            QubitAcl::forwardUnauthorized();
        }

        // Impose limit to what nodeLimit parameter can be set to
        $maxItemsPerPage = sfConfig::get('app_treeview_items_per_page_max', 10000);
        if (
            !intval($request->nodeLimit)
            || $request->nodeLimit < 1
            || $request->nodeLimit > $maxItemsPerPage
        ) {
            $request->nodeLimit = $maxItemsPerPage;
        }

        // Allow the ability to page through children
        $options = [
            'skip' => $request->skip,
            'limit' => $request->nodeLimit,
            // #317 (artefactual/atom#2447): order siblings by the treeview sort setting
            'memorySort' => true,
        ];

        // On first load, retrieve the ancestors of the selected resource, the
        // resource and its siblings, otherwise get only the resource's siblings
        if (
            filter_var(
                $request->getParameter('firstLoad', false),
                FILTER_VALIDATE_BOOLEAN
            )
        ) {
            $data = $this->getAncestorsAndSiblings($options);
        } else {
            $data = $this->getChildren($this->resource->id, $options);
        }

        return $this->renderText(json_encode($data));
    }

    /**
     * Same as the parent, but the in-memory sort follows the "Sort (information
     * object)" setting and the user's culture (see AhgCore\Services\TreeviewSort)
     * instead of base's memorySort(), which orders by display text and would undo
     * the manual order kept when the setting is "none".
     *
     * ponytail: sorts one page of siblings; with more siblings than nodeLimit
     * (default and max app_treeview_items_per_page_max, 10000) each page is
     * sorted on its own. Upgrade path: sort in the search query instead.
     *
     * @param mixed $results search result set
     * @param array $options optional arguments
     *
     * @return array treeview data
     */
    protected function formatResultsData($results, $options)
    {
        if (empty($options['memorySort'])) {
            return parent::formatResultsData($results, $options);
        }

        require_once dirname(__DIR__, 3).'/lib/Services/TreeviewSort.php';

        $rows = [];
        foreach ($results as $result) {
            $rows[] = ['node' => $this->formatResultData($result, $options), 'record' => $result->getData()];
        }

        return [
            'nodes' => \AhgCore\Services\TreeviewSort::sortNodes(
                $rows,
                (string) sfConfig::get('app_sort_treeview_informationobject', 'none'),
                (string) $this->culture
            ),
            'total' => $results->getTotalHits(),
        ];
    }

    /**
     * Count children without calling IndexWrapper::count(), which does not exist.
     *
     * CH-000104. Base's DefaultFullTreeViewAction::countChildren()
     * (apps/qubit/modules/default/actions/fullTreeViewAction.class.php:241) ends in
     * ->getIndex('QubitInformationObject')->count(...). The OpenSearch migration
     * replaced Elastica with arOpenSearchPlugin's IndexWrapper, which exposes
     * search() but never got a count(), so every call raised
     * "Call to undefined method IndexWrapper::count()". It logged while the page
     * still returned HTTP 200, which is why nobody reported it.
     *
     * Both the caller and IndexWrapper are locked base AtoM. This class already
     * extends DefaultFullTreeViewAction, so overriding the one broken method here
     * fixes it from the plugin side without touching base or shadowing a module.
     *
     * search() with limit 0 returns no documents and a populated total, which is
     * exactly what count() was being asked for.
     *
     * @param mixed $id
     * @param array $options
     *
     * @return int number of children
     */
    protected function countChildren($id, $options = [])
    {
        $term = new \Elastica\Query\Term(['parentId' => $id]);
        $options['limit'] = 0;

        $query = $this->getElasticSearchQuery($term, $options);

        return QubitSearch::getInstance()
            ->index
            ->getIndex('QubitInformationObject')
            ->search($query->getQuery(false, false))
            ->getTotalHits();
    }

    /**
     * Same as the parent, but leaves out descriptions hidden from this user, so
     * node lists, totals and child counts all agree.
     */
    protected function getElasticSearchQuery($term, $options = [])
    {
        $query = parent::getElasticSearchQuery($term, $options);
        if (!empty($this->hiddenIds)) {
            $query->queryBool->addMustNot(
                new \Elastica\Query\Terms('_id', array_map('strval', $this->hiddenIds))
            );
        }

        return $query;
    }

    /** Loads the hidden ids for this request. Fails closed. */
    private function isHiddenFromUser(): bool
    {
        try {
            $userId = $this->getUser()->isAuthenticated() ? (int) $this->getUser()->getAttribute('user_id') : null;
            $this->hiddenIds = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()
                ->getRestrictedObjectIds($userId ?: null);
            if ([] === $this->hiddenIds) {
                return false;
            }
            if (in_array((int) $this->resource->id, $this->hiddenIds, true)) {
                return true;
            }

            return \Illuminate\Database\Capsule\Manager::table('information_object')
                ->where('lft', '<', $this->resource->lft)
                ->where('rgt', '>', $this->resource->rgt)
                ->whereIn('id', $this->hiddenIds)
                ->exists();
        } catch (\Throwable $e) {
            error_log('fullWidthTreeView.visibility_failed: '.$e->getMessage());

            return true;
        }
    }

    /**
     * Same as the parent, but takes the hit with getResults() instead of
     * current(): arOpenSearchPlugin's result set has no current(), so the
     * first tree load failed on OpenSearch sites. Elastica's ResultSet has
     * getResults() too.
     */
    protected function getElasticSearchResult($id, $options = [])
    {
        $results = $this->doElasticsearchQuery(
            new \Elastica\Query\Term(['_id' => $id]),
            $options
        );

        if (0 === $results->count()) {
            return null;
        }

        return $results->getResults()[0] ?? null;
    }
}
