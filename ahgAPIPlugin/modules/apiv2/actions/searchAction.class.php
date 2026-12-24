<?php

require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiVisibility.php';
use AtomFramework\Http\Controllers\AhgApiController;
class apiv2SearchAction extends AhgApiController
{
    public function POST($request, $data = null)
    {
        if (!$this->hasScope('read')) {
            return $this->error(403, 'Forbidden', 'Read scope required');
        }

        $queryStr = (string) ($data['query'] ?? '');
        $limit = max(1, min((int) ($data['limit'] ?? 10), 100));
        $skip = max(0, (int) ($data['skip'] ?? 0));
        $filters = $data['filters'] ?? [];

        if (empty($queryStr)) {
            return $this->error(400, 'Bad Request', 'query is required');
        }

        // Descriptions hidden from this caller are excluded in the search
        // itself, so the total is right as well as the rows. Unknown = none.
        $hidden = ApiVisibility::hiddenIds($this->getUser());
        if (null === $hidden) {
            return $this->answer($request, 0, $limit, $skip, []);
        }

        try {
            // Dual-mode: Framework SearchService (standalone) or Elastica (legacy)
            if (class_exists('\\AtomFramework\\Services\\Search\\SearchService')) {
                $page = (int) floor($skip / max($limit, 1)) + 1;
                $searchFilters = [];
                if (!empty($filters['repository'])) {
                    $searchFilters['repository'] = $filters['repository'];
                }
                if (!empty($filters['level'])) {
                    $searchFilters['level'] = (int) $filters['level'];
                }

                $result = \AtomFramework\Services\Search\SearchService::search($queryStr, [
                    'entityType' => 'informationobject',
                    'filters' => $searchFilters,
                    'page' => $page,
                    'limit' => $limit,
                    'publicationStatus' => 'published',
                    'excludeIds' => $hidden,
                ]);

                $results = [];
                foreach ($result['hits'] ?? [] as $hit) {
                    $results[] = [
                        'id' => $hit['id'] ?? null,
                        'slug' => $hit['slug'] ?? null,
                        'title' => $hit['title'] ?? null,
                        'level_of_description' => $hit['level'] ?? null,
                        'score' => $hit['_score'] ?? 0,
                    ];
                }

                return $this->answer($request, (int) ($result['total'] ?? 0), $limit, $skip, $results);
            }

            // Legacy: Elastica via QubitSearch
            $client = QubitSearch::getInstance()->client;

            $esQuery = new \Elastica\Query\BoolQuery();
            $esQuery->addMust(new \Elastica\Query\QueryString($queryStr));
            if ([] !== $hidden) {
                $esQuery->addMustNot(new \Elastica\Query\Ids(array_map('strval', $hidden)));
            }
            // Published records only, as the framework search does: drafts are left
            // out of the count as well as the rows.
            $esQuery->addFilter(new \Elastica\Query\Term(['publicationStatusId' => 160]));

            if (!empty($filters['repository'])) {
                $esQuery->addFilter(new \Elastica\Query\Term(['repository.slug' => $filters['repository']]));
            }
            if (!empty($filters['level'])) {
                $esQuery->addFilter(new \Elastica\Query\Term(['levelOfDescriptionId' => $filters['level']]));
            }

            $query = new \Elastica\Query($esQuery);
            $query->setSize($limit);
            $query->setFrom($skip);

            $resultSet = QubitSearch::getInstance()->index->getType('QubitInformationObject')->search($query);

            $results = [];
            foreach ($resultSet->getResults() as $hit) {
                $source = $hit->getSource();
                $results[] = [
                    'id' => $hit->getId(),
                    'slug' => $source['slug'] ?? null,
                    'title' => $source['i18n']['en']['title'] ?? null,
                    'level_of_description' => $source['levelOfDescription'] ?? null,
                    'score' => $hit->getScore(),
                ];
            }

            return $this->answer($request, (int) $resultSet->getTotalHits(), $limit, $skip, $results);
        } catch (Exception $e) {
            error_log('api.search_failed: '.$e->getMessage());

            return $this->error(500, 'Search Error', 'The search could not be run.');
        }
    }

    /**
     * Last check on every hit, then the answer. A hit the index still holds but
     * the caller may not see (an index not yet updated) is dropped and taken off
     * the total too, so the count does not betray it; total_exact says so.
     */
    private function answer($request, int $total, int $limit, int $skip, array $rows)
    {
        $visible = ApiVisibility::filterRows($rows, $this->getUser());
        $dropped = count($rows) - count($visible);
        $total = max(count($visible) + $skip, $total - $dropped);
        if (count($visible) < $limit && 0 === $dropped) {
            $total = min($total, $skip + count($visible));
        }

        return $this->success([
            'total' => $total,
            'total_exact' => 0 === $dropped,
            'limit' => $limit,
            'skip' => $skip,
            'results' => $visible,
        ]);
    }
}
