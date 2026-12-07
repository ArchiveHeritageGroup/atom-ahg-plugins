<?php

use AtomFramework\Http\Controllers\AhgController;
class exportActions extends AhgController
{
    public function boot(): void
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        // SECURITY: export dumps full catalogue rows incl. unpublished records
        // and repository contact PII - restrict to editors/administrators
        // (was any authenticated user, e.g. a self-registered researcher).
        if (!$this->getUser()->isAdministrator() && !$this->getUser()->hasCredential('editor')) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
    }

    /**
     * Export dashboard/index
     */
    public function executeIndex($request)
    {
        $this->exportFormats = [
            'ead' => ['name' => 'EAD 2002', 'description' => 'Encoded Archival Description'],
            'dc' => ['name' => 'Dublin Core', 'description' => 'Simple Dublin Core XML'],
            'mods' => ['name' => 'MODS', 'description' => 'Metadata Object Description Schema'],
            'csv' => ['name' => 'CSV', 'description' => 'Comma-separated values'],
            'json' => ['name' => 'JSON', 'description' => 'JavaScript Object Notation'],
        ];
    }

    /**
     * CSV Export page and download
     */
    public function executeCsv($request)
    {
        $DB = \Illuminate\Database\Capsule\Manager::class;

        $this->format = 'csv';
        $this->formatName = 'CSV Export (ISAD-G)';

        // Get repositories for filter (Repository extends Actor, so name is in actor_i18n)
        $this->repositories = $DB::table('repository')
            ->join('actor_i18n', 'repository.id', '=', 'actor_i18n.id')
            ->where('actor_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->select('repository.id', 'actor_i18n.authorized_form_of_name as name')
            ->get();

        // Get levels of description
        $this->levels = $DB::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', '=', QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID)
            ->where('term_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->orderBy('term_i18n.name')
            ->select('term.id', 'term_i18n.name')
            ->get();

        // Handle export
        if ($request->isMethod('post')) {
            return $this->processCsvExport($request, $DB);
        }
    }

    /**
     * Process CSV export
     */
    protected function processCsvExport($request, $DB)
    {
        $repositoryId = $request->getParameter('repository_id');
        $levelIds = $request->getParameter('level_ids', []);
        $parentSlug = trim($request->getParameter('parent_slug', ''));
        $includeDescendants = $request->getParameter('include_descendants', false);

        // Build query
        $query = $DB::table('information_object as io')
            ->join('information_object_i18n as ioi', 'io.id', '=', 'ioi.id')
            ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->where('io.id', '!=', QubitInformationObject::ROOT_ID);

        if ($repositoryId) {
            $this->whereInRepository($query, (int) $repositoryId);
        }

        if (!empty($levelIds)) {
            $query->whereIn('io.level_of_description_id', $levelIds);
        }

        if ($parentSlug) {
            $parent = $DB::table('slug')->where('slug', '=', $parentSlug)->first();
            if ($parent) {
                $parentObj = $DB::table('information_object')->where('id', '=', $parent->object_id)->first();
                if ($parentObj) {
                    if ($includeDescendants) {
                        $query->where('io.lft', '>', $parentObj->lft)
                            ->where('io.rgt', '<', $parentObj->rgt);
                    } else {
                        $query->where('io.parent_id', '=', $parent->object_id);
                    }
                }
            }
        }

        $records = $query->select([
            'io.id',
            'io.identifier',
            'io.level_of_description_id',
            'io.repository_id',
            'io.parent_id',
            'ioi.title',
            'ioi.scope_and_content',
            'ioi.extent_and_medium',
            'ioi.archival_history',
            'ioi.arrangement',
            'ioi.access_conditions',
            'ioi.reproduction_conditions',
            'ioi.physical_characteristics',
            'ioi.finding_aids',
            'ioi.location_of_originals',
            'ioi.location_of_copies',
            'ioi.related_units_of_description',
        ])->orderBy('io.lft')->get();

        // Build CSV
        $columns = [
            'legacyId', 'identifier', 'title', 'levelOfDescription', 'repository',
            'scopeAndContent', 'extentAndMedium', 'archivalHistory', 'arrangement',
            'accessConditions', 'reproductionConditions', 'physicalCharacteristics',
            'findingAids', 'locationOfOriginals', 'locationOfCopies',
            'relatedUnitsOfDescription', 'eventDates', 'subjectAccessPoints',
            'placeAccessPoints', 'nameAccessPoints',
        ];

        $output = fopen('php://temp', 'r+');
        fputcsv($output, $columns);

        foreach ($records as $r) {
            // Get level name
            $levelName = '';
            if ($r->level_of_description_id) {
                $levelName = $DB::table('term_i18n')
                    ->where('id', '=', $r->level_of_description_id)
                    ->where('culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                    ->value('name') ?? '';
            }

            // Get repository name
            $repoName = '';
            if ($r->repository_id) {
                $repoName = $DB::table('repository_i18n')
                    ->where('id', '=', $r->repository_id)
                    ->where('culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                    ->value('authorized_form_of_name') ?? '';
            }

            // Get dates
            $dates = $DB::table('event')
                ->join('event_i18n', 'event.id', '=', 'event_i18n.id')
                ->where('event.object_id', '=', $r->id)
                ->where('event_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->pluck('event_i18n.date')
                ->filter()
                ->implode('|');

            // Get subjects
            $subjects = $DB::table('object_term_relation')
                ->join('term_i18n', 'object_term_relation.term_id', '=', 'term_i18n.id')
                ->join('term', 'object_term_relation.term_id', '=', 'term.id')
                ->where('object_term_relation.object_id', '=', $r->id)
                ->where('term.taxonomy_id', '=', QubitTaxonomy::SUBJECT_ID)
                ->where('term_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->pluck('term_i18n.name')
                ->implode('|');

            // Get places
            $places = $DB::table('object_term_relation')
                ->join('term_i18n', 'object_term_relation.term_id', '=', 'term_i18n.id')
                ->join('term', 'object_term_relation.term_id', '=', 'term.id')
                ->where('object_term_relation.object_id', '=', $r->id)
                ->where('term.taxonomy_id', '=', QubitTaxonomy::PLACE_ID)
                ->where('term_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->pluck('term_i18n.name')
                ->implode('|');

            // Get names
            $names = $DB::table('relation')
                ->join('actor_i18n', 'relation.object_id', '=', 'actor_i18n.id')
                ->where('relation.subject_id', '=', $r->id)
                ->where('relation.type_id', '=', QubitTerm::NAME_ACCESS_POINT_ID)
                ->where('actor_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->pluck('actor_i18n.authorized_form_of_name')
                ->implode('|');

            fputcsv($output, [
                $r->id,
                $r->identifier,
                $r->title,
                $levelName,
                $repoName,
                $r->scope_and_content,
                $r->extent_and_medium,
                $r->archival_history,
                $r->arrangement,
                $r->access_conditions,
                $r->reproduction_conditions,
                $r->physical_characteristics,
                $r->finding_aids,
                $r->location_of_originals,
                $r->location_of_copies,
                $r->related_units_of_description,
                $dates,
                $subjects,
                $places,
                $names,
            ]);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        $filename = 'atom_csv_export_' . date('Y-m-d_His') . '.csv';
        $this->getResponse()->setContentType('text/csv');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->getResponse()->setContent($csv);

        return sfView::NONE;
    }

    /**
     * EAD Export page and download
     */
    public function executeEad($request)
    {
        $DB = \Illuminate\Database\Capsule\Manager::class;

        $this->format = 'ead';
        $this->formatName = 'EAD 2002 Export';

        // Get repositories (Repository extends Actor, so name is in actor_i18n)
        $this->repositories = $DB::table('repository')
            ->join('actor_i18n', 'repository.id', '=', 'actor_i18n.id')
            ->where('actor_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->select('repository.id', 'actor_i18n.authorized_form_of_name as name')
            ->get();

        // Get top-level fonds for selection
        $fondsLevelId = $DB::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', '=', QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID)
            ->where('term_i18n.name', 'LIKE', '%fonds%')
            ->where('term_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->value('term.id');

        $this->fonds = $DB::table('information_object as io')
            ->join('information_object_i18n as ioi', 'io.id', '=', 'ioi.id')
            ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->where('io.parent_id', '=', QubitInformationObject::ROOT_ID)
            ->orderBy('ioi.title')
            ->select('io.id', 'ioi.title', 'io.identifier')
            ->get();

        // Handle export
        if ($request->isMethod('post')) {
            return $this->processEadExport($request, $DB);
        }
    }

    /**
     * Process EAD export
     */
    protected function processEadExport($request, $DB)
    {
        $objectId = (int) $request->getParameter('object_id');
        $includeDescendants = $request->getParameter('include_descendants', true);

        if (!$objectId) {
            $this->getUser()->setFlash('error', 'Please select a record to export');
            $this->redirect(['module' => 'export', 'action' => 'ead']);
        }

        $record = $DB::table('information_object as io')
            ->join('information_object_i18n as ioi', 'io.id', '=', 'ioi.id')
            ->where('io.id', '=', $objectId)
            ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->first();

        if (!$record) {
            $this->getUser()->setFlash('error', 'Record not found');
            $this->redirect(['module' => 'export', 'action' => 'ead']);
        }

        // Build EAD XML
        $xml = $this->buildEadXml($record, $DB, $includeDescendants);

        $filename = 'ead_' . ($record->identifier ?: $objectId) . '_' . date('Y-m-d') . '.xml';
        $this->getResponse()->setContentType('application/xml');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->getResponse()->setContent($xml);

        return sfView::NONE;
    }

    /**
     * Build EAD XML document
     */
    protected function buildEadXml($record, $DB, $includeDescendants)
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        // EAD root
        $ead = $dom->createElementNS('urn:isbn:1-931666-22-9', 'ead');
        $ead->setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
        // setAttributeNS declares xmlns:xsi itself; setting it by hand as well made the
        // attribute appear twice and the file invalid XML ("Attribute xmlns:xsi redefined").
        $ead->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation',
            'urn:isbn:1-931666-22-9 http://www.loc.gov/ead/ead.xsd');
        $dom->appendChild($ead);

        // eadheader
        $header = $dom->createElement('eadheader');
        $header->setAttribute('langencoding', 'iso639-2b');
        $header->setAttribute('countryencoding', 'iso3166-1');
        $header->setAttribute('dateencoding', 'iso8601');
        $header->setAttribute('repositoryencoding', 'iso15511');
        $ead->appendChild($header);

        // eadid
        $eadid = $dom->createElement('eadid', htmlspecialchars($record->identifier ?? 'ead-' . $record->id));
        $header->appendChild($eadid);

        // filedesc
        $filedesc = $dom->createElement('filedesc');
        $header->appendChild($filedesc);

        $titlestmt = $dom->createElement('titlestmt');
        $filedesc->appendChild($titlestmt);

        $titleproper = $dom->createElement('titleproper', htmlspecialchars($record->title ?? 'Untitled'));
        $titlestmt->appendChild($titleproper);

        // profiledesc
        $profiledesc = $dom->createElement('profiledesc');
        $header->appendChild($profiledesc);

        $creation = $dom->createElement('creation');
        $creation->appendChild($dom->createTextNode('Exported from AtoM on '));
        $date = $dom->createElement('date', date('Y-m-d'));
        $creation->appendChild($date);
        $profiledesc->appendChild($creation);

        // archdesc
        $archdesc = $dom->createElement('archdesc');
        $archdesc->setAttribute('level', $this->getEadLevel($record->level_of_description_id, $DB));
        $ead->appendChild($archdesc);

        // did
        $did = $dom->createElement('did');
        $archdesc->appendChild($did);

        if ($record->identifier) {
            $unitid = $dom->createElement('unitid', htmlspecialchars($record->identifier));
            $did->appendChild($unitid);
        }

        $unittitle = $dom->createElement('unittitle', htmlspecialchars($record->title ?? 'Untitled'));
        $did->appendChild($unittitle);

        // Get dates
        $dates = $DB::table('event')
            ->join('event_i18n', 'event.id', '=', 'event_i18n.id')
            ->where('event.object_id', '=', $record->id)
            ->where('event_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->first();

        if ($dates && $dates->date) {
            $unitdate = $dom->createElement('unitdate', htmlspecialchars($dates->date));
            $did->appendChild($unitdate);
        }

        if ($record->extent_and_medium) {
            $physdesc = $dom->createElement('physdesc', htmlspecialchars($record->extent_and_medium));
            $did->appendChild($physdesc);
        }

        // Scope and content
        if ($record->scope_and_content) {
            $scopecontent = $dom->createElement('scopecontent');
            $p = $dom->createElement('p', htmlspecialchars($record->scope_and_content));
            $scopecontent->appendChild($p);
            $archdesc->appendChild($scopecontent);
        }

        // Arrangement
        if ($record->arrangement) {
            $arrangement = $dom->createElement('arrangement');
            $p = $dom->createElement('p', htmlspecialchars($record->arrangement));
            $arrangement->appendChild($p);
            $archdesc->appendChild($arrangement);
        }

        // Access restrictions
        if ($record->access_conditions) {
            $accessrestrict = $dom->createElement('accessrestrict');
            $p = $dom->createElement('p', htmlspecialchars($record->access_conditions));
            $accessrestrict->appendChild($p);
            $archdesc->appendChild($accessrestrict);
        }

        // Use restrictions
        if ($record->reproduction_conditions) {
            $userestrict = $dom->createElement('userestrict');
            $p = $dom->createElement('p', htmlspecialchars($record->reproduction_conditions));
            $userestrict->appendChild($p);
            $archdesc->appendChild($userestrict);
        }

        // Custodial history
        if ($record->archival_history) {
            $custodhist = $dom->createElement('custodhist');
            $p = $dom->createElement('p', htmlspecialchars($record->archival_history));
            $custodhist->appendChild($p);
            $archdesc->appendChild($custodhist);
        }

        // Control access (subjects)
        $subjects = $DB::table('object_term_relation')
            ->join('term_i18n', 'object_term_relation.term_id', '=', 'term_i18n.id')
            ->join('term', 'object_term_relation.term_id', '=', 'term.id')
            ->where('object_term_relation.object_id', '=', $record->id)
            ->where('term.taxonomy_id', '=', QubitTaxonomy::SUBJECT_ID)
            ->where('term_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->pluck('term_i18n.name');

        if ($subjects->count() > 0) {
            $controlaccess = $dom->createElement('controlaccess');
            foreach ($subjects as $subject) {
                $subj = $dom->createElement('subject', htmlspecialchars($subject));
                $controlaccess->appendChild($subj);
            }
            $archdesc->appendChild($controlaccess);
        }

        // Include descendants (dsc)
        if ($includeDescendants) {
            $children = $DB::table('information_object as io')
                ->join('information_object_i18n as ioi', 'io.id', '=', 'ioi.id')
                ->where('io.parent_id', '=', $record->id)
                ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->orderBy('io.lft')
                ->get();

            if ($children->count() > 0) {
                $dsc = $dom->createElement('dsc');
                $archdesc->appendChild($dsc);

                foreach ($children as $child) {
                    $this->addEadComponent($dom, $dsc, $child, $DB);
                }
            }
        }

        return $dom->saveXML();
    }

    /**
     * Add EAD component (c) element for child record
     */
    protected function addEadComponent($dom, $parent, $record, $DB)
    {
        $c = $dom->createElement('c');
        $c->setAttribute('level', $this->getEadLevel($record->level_of_description_id, $DB));
        $parent->appendChild($c);

        $did = $dom->createElement('did');
        $c->appendChild($did);

        if ($record->identifier) {
            $unitid = $dom->createElement('unitid', htmlspecialchars($record->identifier));
            $did->appendChild($unitid);
        }

        $unittitle = $dom->createElement('unittitle', htmlspecialchars($record->title ?? 'Untitled'));
        $did->appendChild($unittitle);

        if ($record->scope_and_content) {
            $scopecontent = $dom->createElement('scopecontent');
            $p = $dom->createElement('p', htmlspecialchars($record->scope_and_content));
            $scopecontent->appendChild($p);
            $c->appendChild($scopecontent);
        }

        // Recurse for children
        $children = $DB::table('information_object as io')
            ->join('information_object_i18n as ioi', 'io.id', '=', 'ioi.id')
            ->where('io.parent_id', '=', $record->id)
            ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->orderBy('io.lft')
            ->get();

        foreach ($children as $child) {
            $this->addEadComponent($dom, $c, $child, $DB);
        }
    }

    /**
     * Get EAD level string from level_of_description_id
     */
    protected function getEadLevel($levelId, $DB)
    {
        if (!$levelId) {
            return 'otherlevel';
        }

        $levelName = $DB::table('term_i18n')
            ->where('id', '=', $levelId)
            ->where('culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->value('name');

        $levelMap = [
            'fonds' => 'fonds',
            'collection' => 'collection',
            'series' => 'series',
            'sub-series' => 'subseries',
            'subseries' => 'subseries',
            'file' => 'file',
            'item' => 'item',
            'class' => 'class',
            'recordgrp' => 'recordgrp',
            'subgrp' => 'subgrp',
        ];

        $level = strtolower($levelName ?? '');

        return $levelMap[$level] ?? 'otherlevel';
    }

    /**
     * Archival descriptions export
     */
    public function executeArchival($request)
    {
        $DB = \Illuminate\Database\Capsule\Manager::class;

        $this->format = $request->getParameter('format', 'ead');

        // Get repositories for filter
        $this->repositories = $DB::table('repository')
            ->join('actor_i18n', 'repository.id', '=', 'actor_i18n.id')
            ->where('actor_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->where('repository.id', '!=', QubitRepository::ROOT_ID)
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->select('repository.id', 'actor_i18n.authorized_form_of_name as name')
            ->get();

        // Get levels of description
        $this->levels = $DB::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', '=', QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID)
            ->where('term_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->orderBy('term_i18n.name')
            ->select('term.id', 'term_i18n.name')
            ->get();

        // Get record count
        $this->recordCount = $DB::table('information_object')
            ->where('id', '!=', QubitInformationObject::ROOT_ID)
            ->count();

        // Handle export
        if ($request->isMethod('post')) {
            $format = $request->getParameter('format', 'csv');
            $repositoryId = $request->getParameter('repository_id');
            $levelIds = $request->getParameter('level_ids', []);
            $limit = (int) $request->getParameter('limit', 0);

            if ($format === 'csv') {
                return $this->processArchivalCsvExport($request, $DB, $repositoryId, $levelIds, $limit);
            } elseif (in_array($format, ['ead', 'dc'], true)) {
                // EAD 2002 and Dublin Core are single-record exports. This page sent
                // the user away to find the record; it now takes the record here
                // (identifier or slug) and hands over to AtoM's own export of it.
                $record = trim((string) $request->getParameter('record'));
                $slug = '' === $record ? null : $DB::table('slug')->where('slug', $record)->value('slug');
                if (!$slug && '' !== $record) {
                    $slug = $DB::table('information_object as io')->join('slug as s', 's.object_id', '=', 'io.id')
                        ->where('io.identifier', $record)->orderBy('io.lft')->value('s.slug');
                }
                if (!$slug) {
                    $this->getUser()->setFlash('error', '' === $record
                        ? 'Enter the record to export (its identifier or slug).'
                        : sprintf('No record with the identifier or slug "%s".', $record));

                    return;
                }
                $this->redirect('/'.$slug.';'.$format.'?sf_format=xml');
            } else {
                $this->getUser()->setFlash('error', 'Choose CSV, EAD 2002 or Dublin Core.');

                return;
            }
        }
    }

    /**
     * Limit $query (alias io) to descriptions held by a repository: through their
     * own repository_id or, when they have none, through their nearest ancestor
     * that has one (AtoM's inheritance). Matching only the record's own column
     * left out every child that inherits its repository from the fonds.
     */
    protected function whereInRepository($query, int $repositoryId): void
    {
        $query->where(function ($q) use ($repositoryId) {
            $q->where('io.repository_id', '=', $repositoryId)
                ->orWhere(function ($q) use ($repositoryId) {
                    $q->whereNull('io.repository_id')
                        ->whereExists(function ($a) use ($repositoryId) {
                            $a->from('information_object as anc')
                                ->whereColumn('anc.lft', '<', 'io.lft')
                                ->whereColumn('anc.rgt', '>', 'io.rgt')
                                ->where('anc.repository_id', '=', $repositoryId)
                                // nearest: no ancestor in between names a repository
                                ->whereNotExists(function ($b) {
                                    $b->from('information_object as mid')
                                        ->whereColumn('mid.lft', '>', 'anc.lft')
                                        ->whereColumn('mid.lft', '<', 'io.lft')
                                        ->whereColumn('mid.rgt', '>', 'io.rgt')
                                        ->whereNotNull('mid.repository_id');
                                });
                        });
                });
        });
    }

    /**
     * Process archival CSV export
     */
    protected function processArchivalCsvExport($request, $DB, $repositoryId, $levelIds, $limit)
    {
        $query = $DB::table('information_object as io')
            ->join('information_object_i18n as ioi', 'io.id', '=', 'ioi.id')
            ->leftJoin('object as o', 'io.id', '=', 'o.id')
            ->leftJoin('slug as s', 'io.id', '=', 's.object_id')
            ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->where('io.id', '!=', QubitInformationObject::ROOT_ID);

        if ($repositoryId) {
            $this->whereInRepository($query, (int) $repositoryId);
        }

        if (!empty($levelIds) && is_array($levelIds)) {
            $query->whereIn('io.level_of_description_id', $levelIds);
        }

        $query->select([
            'io.id',
            'io.identifier',
            'io.level_of_description_id',
            'io.repository_id',
            'io.parent_id',
            's.slug',
            'ioi.title',
            'ioi.scope_and_content',
            'ioi.extent_and_medium',
            'ioi.archival_history',
            'ioi.arrangement',
            'ioi.access_conditions',
            'ioi.reproduction_conditions',
            'ioi.physical_characteristics',
            'ioi.finding_aids',
            'o.created_at',
            'o.updated_at',
        ]);

        $query->orderBy('io.lft');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $records = $query->get();

        // Dates and creators: AtoM keeps both as events (creation, accumulation...).
        // The export had neither. One query for all records, written in AtoM's own
        // CSV import columns, several events joined with "|", so the file reads back.
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $events = [];
        foreach (array_chunk($records->pluck('id')->all(), 1000) as $ids) {
            $rows = $DB::table('event as e')
                ->leftJoin('event_i18n as ei', function ($j) use ($culture) {
                    $j->on('ei.id', '=', 'e.id')->where('ei.culture', '=', $culture);
                })
                ->leftJoin('term_i18n as ti', function ($j) use ($culture) {
                    $j->on('ti.id', '=', 'e.type_id')->where('ti.culture', '=', $culture);
                })
                ->leftJoin('actor_i18n as ai', function ($j) use ($culture) {
                    $j->on('ai.id', '=', 'e.actor_id')->where('ai.culture', '=', $culture);
                })
                ->whereIn('e.object_id', $ids)
                ->orderBy('e.object_id')->orderBy('e.id')
                ->get(['e.object_id', 'e.start_date', 'e.end_date', 'ei.date', 'ti.name as type', 'ai.authorized_form_of_name as actor']);
            foreach ($rows as $ev) {
                $events[(int) $ev->object_id][] = $ev;
            }
        }
        $eventCol = function (int $id, string $field) use (&$events): string {
            return implode('|', array_map(fn ($ev) => str_replace('|', '/', (string) ($ev->{$field} ?? '')), $events[$id] ?? []));
        };

        // Build CSV
        $columns = [
            'legacyId', 'identifier', 'slug', 'title', 'levelOfDescription',
            'repository', 'parentId', 'scopeAndContent', 'extentAndMedium',
            'archivalHistory', 'arrangement', 'accessConditions',
            'reproductionConditions', 'physicalCharacteristics', 'findingAids',
            'eventActors', 'eventTypes', 'eventDates', 'eventStartDates', 'eventEndDates',
            'createdAt', 'updatedAt',
        ];

        $output = fopen('php://temp', 'r+');
        fputcsv($output, $columns);

        foreach ($records as $r) {
            // Get level name
            $levelName = '';
            if ($r->level_of_description_id) {
                $levelName = $DB::table('term_i18n')
                    ->where('id', '=', $r->level_of_description_id)
                    ->where('culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                    ->value('name') ?? '';
            }

            // Get repository name
            $repoName = '';
            if ($r->repository_id) {
                $repoName = $DB::table('actor_i18n')
                    ->where('id', '=', $r->repository_id)
                    ->where('culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                    ->value('authorized_form_of_name') ?? '';
            }

            fputcsv($output, [
                $r->id,
                $r->identifier,
                $r->slug,
                $r->title,
                $levelName,
                $repoName,
                $r->parent_id,
                $r->scope_and_content,
                $r->extent_and_medium,
                $r->archival_history,
                $r->arrangement,
                $r->access_conditions,
                $r->reproduction_conditions,
                $r->physical_characteristics,
                $r->finding_aids,
                $eventCol((int) $r->id, 'actor'),
                $eventCol((int) $r->id, 'type'),
                $eventCol((int) $r->id, 'date'),
                $eventCol((int) $r->id, 'start_date'),
                $eventCol((int) $r->id, 'end_date'),
                $r->created_at,
                $r->updated_at,
            ]);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        $filename = 'atom_archival_export_' . date('Y-m-d_His') . '.csv';
        $this->getResponse()->setContentType('text/csv');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->getResponse()->setContent($csv);

        return sfView::NONE;
    }

    /**
     * Authority records export
     */
    public function executeAuthority($request)
    {
        $DB = \Illuminate\Database\Capsule\Manager::class;

        $this->format = $request->getParameter('format', 'eac');

        // Get entity types for filter
        $this->entityTypes = $DB::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', '=', QubitTaxonomy::ACTOR_ENTITY_TYPE_ID)
            ->where('term_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->orderBy('term_i18n.name')
            ->select('term.id', 'term_i18n.name')
            ->get();

        // Get actor count
        // Authority records only: users, repositories, donors and rights holders are
        // also rows of `actor` (their own object class) and were counted and exported.
        $this->actorCount = $DB::table('actor')
            ->join('object', 'object.id', '=', 'actor.id')
            ->where('object.class_name', 'QubitActor')
            ->where('actor.id', '!=', QubitActor::ROOT_ID)
            ->count();

        // Handle export
        if ($request->isMethod('post')) {
            $format = $request->getParameter('format', 'eac');
            $entityTypeId = $request->getParameter('entity_type_id');
            $limit = (int) $request->getParameter('limit', 0);

            $query = $DB::table('actor as a')
                ->join('actor_i18n as ai', 'a.id', '=', 'ai.id')
                ->leftJoin('object as o', 'a.id', '=', 'o.id')
                ->where('ai.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->where('a.id', '!=', QubitActor::ROOT_ID)
                // Authority records only (see the count above): this exported user
                // accounts, repositories and donors as empty "Unknown" authorities.
                ->where('o.class_name', 'QubitActor');

            if ($entityTypeId) {
                $query->where('a.entity_type_id', '=', $entityTypeId);
            }

            $query->select([
                'a.id',
                'a.entity_type_id',
                'a.description_identifier',
                'a.corporate_body_identifiers',
                'ai.authorized_form_of_name',
                'ai.dates_of_existence',
                'ai.history',
                'ai.places',
                'ai.legal_status',
                'ai.functions',
                'ai.mandates',
                'ai.internal_structures',
                'ai.general_context',
                'o.created_at',
                'o.updated_at',
            ]);

            $query->orderBy('ai.authorized_form_of_name');

            if ($limit > 0) {
                $query->limit($limit);
            }

            $actors = $query->get();

            if ($format === 'csv') {
                return $this->exportAuthorityToCsv($actors, $DB);
            } else {
                return $this->exportAuthorityToEac($actors, $DB);
            }
        }
    }

    /**
     * Export authority records to CSV
     */
    protected function exportAuthorityToCsv($actors, $DB)
    {
        $columns = [
            'legacyId', 'descriptionIdentifier', 'authorizedFormOfName', 'entityType',
            'datesOfExistence', 'history', 'places', 'legalStatus', 'functions',
            'mandates', 'internalStructures', 'generalContext', 'corporateBodyIdentifiers',
        ];

        $output = fopen('php://temp', 'r+');
        fputcsv($output, $columns);

        foreach ($actors as $actor) {
            $entityType = '';
            if ($actor->entity_type_id) {
                $entityType = $DB::table('term_i18n')
                    ->where('id', '=', $actor->entity_type_id)
                    ->where('culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                    ->value('name') ?? '';
            }

            fputcsv($output, [
                $actor->id,
                $actor->description_identifier,
                $actor->authorized_form_of_name,
                $entityType,
                $actor->dates_of_existence,
                $actor->history,
                $actor->places,
                $actor->legal_status,
                $actor->functions,
                $actor->mandates,
                $actor->internal_structures,
                $actor->general_context,
                $actor->corporate_body_identifiers,
            ]);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        $filename = 'atom_authority_export_' . date('Y-m-d_His') . '.csv';
        $this->getResponse()->setContentType('text/csv');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->getResponse()->setContent($csv);

        return sfView::NONE;
    }

    /**
     * Export authority records to EAC-CPF XML
     */
    protected function exportAuthorityToEac($actors, $DB)
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        // Root element - eac-cpf collection
        $root = $dom->createElement('eac-cpf-collection');
        $root->setAttribute('xmlns', 'urn:isbn:1-931666-33-4');
        $root->setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
        // setAttributeNS declares xmlns:xsi itself; setting it by hand as well made the
        // attribute appear twice and the file invalid XML ("Attribute xmlns:xsi redefined").
        $root->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:schemaLocation',
            'urn:isbn:1-931666-33-4 http://eac.staatsbibliothek-berlin.de/schema/cpf.xsd');
        $dom->appendChild($root);

        foreach ($actors as $actor) {
            $eacCpf = $this->buildEacCpfRecord($dom, $actor, $DB);
            $root->appendChild($eacCpf);
        }

        $xml = $dom->saveXML();

        $filename = 'atom_eac_export_' . date('Y-m-d_His') . '.xml';
        $this->getResponse()->setContentType('application/xml');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->getResponse()->setContent($xml);

        return sfView::NONE;
    }

    /**
     * Build single EAC-CPF record
     */
    protected function buildEacCpfRecord($dom, $actor, $DB)
    {
        $eacCpf = $dom->createElement('eac-cpf');

        // Control section
        $control = $dom->createElement('control');
        $eacCpf->appendChild($control);

        // Record ID
        $recordId = $dom->createElement('recordId', 'actor-' . $actor->id);
        $control->appendChild($recordId);

        // Maintenance status
        $maintenanceStatus = $dom->createElement('maintenanceStatus', 'revised');
        $control->appendChild($maintenanceStatus);

        // Maintenance agency
        $maintenanceAgency = $dom->createElement('maintenanceAgency');
        $agencyName = $dom->createElement('agencyName', $this->config('app_siteTitle', 'AtoM'));
        $maintenanceAgency->appendChild($agencyName);
        $control->appendChild($maintenanceAgency);

        // Maintenance history
        $maintenanceHistory = $dom->createElement('maintenanceHistory');
        $maintenanceEvent = $dom->createElement('maintenanceEvent');

        $eventType = $dom->createElement('eventType', 'created');
        $maintenanceEvent->appendChild($eventType);

        $eventDateTime = $dom->createElement('eventDateTime', $actor->created_at ?? date('Y-m-d'));
        $maintenanceEvent->appendChild($eventDateTime);

        $agentType = $dom->createElement('agentType', 'machine');
        $maintenanceEvent->appendChild($agentType);

        $agent = $dom->createElement('agent', 'AtoM Export');
        $maintenanceEvent->appendChild($agent);

        $maintenanceHistory->appendChild($maintenanceEvent);
        $control->appendChild($maintenanceHistory);

        // CPF Description
        $cpfDescription = $dom->createElement('cpfDescription');
        $eacCpf->appendChild($cpfDescription);

        // Identity
        $identity = $dom->createElement('identity');
        $cpfDescription->appendChild($identity);

        // Entity type
        $entityType = $this->getEacEntityType($actor->entity_type_id, $DB);
        $entityTypeEl = $dom->createElement('entityType', $entityType);
        $identity->appendChild($entityTypeEl);

        // Name entry
        $nameEntry = $dom->createElement('nameEntry');
        $part = $dom->createElement('part', htmlspecialchars($actor->authorized_form_of_name ?? 'Unknown'));
        $nameEntry->appendChild($part);
        $authorizedForm = $dom->createElement('authorizedForm', 'local');
        $nameEntry->appendChild($authorizedForm);
        $identity->appendChild($nameEntry);

        // Description
        $description = $dom->createElement('description');
        $cpfDescription->appendChild($description);

        // Existence dates
        if ($actor->dates_of_existence) {
            $existDates = $dom->createElement('existDates');
            $dateRange = $dom->createElement('dateRange');
            $fromDate = $dom->createElement('fromDate', htmlspecialchars($actor->dates_of_existence));
            $dateRange->appendChild($fromDate);
            $existDates->appendChild($dateRange);
            $description->appendChild($existDates);
        }

        // Places
        if ($actor->places) {
            $places = $dom->createElement('places');
            $place = $dom->createElement('place');
            $placeEntry = $dom->createElement('placeEntry', htmlspecialchars($actor->places));
            $place->appendChild($placeEntry);
            $places->appendChild($place);
            $description->appendChild($places);
        }

        // Legal status
        if ($actor->legal_status) {
            $legalStatuses = $dom->createElement('legalStatuses');
            $legalStatus = $dom->createElement('legalStatus');
            $term = $dom->createElement('term', htmlspecialchars($actor->legal_status));
            $legalStatus->appendChild($term);
            $legalStatuses->appendChild($legalStatus);
            $description->appendChild($legalStatuses);
        }

        // Functions
        if ($actor->functions) {
            $functions = $dom->createElement('functions');
            $function = $dom->createElement('function');
            $term = $dom->createElement('term', htmlspecialchars($actor->functions));
            $function->appendChild($term);
            $functions->appendChild($function);
            $description->appendChild($functions);
        }

        // Mandates
        if ($actor->mandates) {
            $mandates = $dom->createElement('mandates');
            $mandate = $dom->createElement('mandate');
            $term = $dom->createElement('term', htmlspecialchars($actor->mandates));
            $mandate->appendChild($term);
            $mandates->appendChild($mandate);
            $description->appendChild($mandates);
        }

        // Structure or genealogy
        if ($actor->internal_structures) {
            $structureOrGenealogy = $dom->createElement('structureOrGenealogy');
            $p = $dom->createElement('p', htmlspecialchars($actor->internal_structures));
            $structureOrGenealogy->appendChild($p);
            $description->appendChild($structureOrGenealogy);
        }

        // General context
        if ($actor->general_context) {
            $generalContext = $dom->createElement('generalContext');
            $p = $dom->createElement('p', htmlspecialchars($actor->general_context));
            $generalContext->appendChild($p);
            $description->appendChild($generalContext);
        }

        // Biography/history
        if ($actor->history) {
            $biogHist = $dom->createElement('biogHist');
            $p = $dom->createElement('p', htmlspecialchars($actor->history));
            $biogHist->appendChild($p);
            $description->appendChild($biogHist);
        }

        return $eacCpf;
    }

    /**
     * Get EAC entity type string
     */
    protected function getEacEntityType($entityTypeId, $DB)
    {
        if (!$entityTypeId) {
            return 'corporateBody';
        }

        $typeName = $DB::table('term_i18n')
            ->where('id', '=', $entityTypeId)
            ->where('culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->value('name');

        $typeMap = [
            'person' => 'person',
            'corporate body' => 'corporateBody',
            'family' => 'family',
        ];

        return $typeMap[strtolower($typeName ?? '')] ?? 'corporateBody';
    }

    /**
     * Repository export
     */
    public function executeRepository($request)
    {
        $DB = \Illuminate\Database\Capsule\Manager::class;

        $this->format = $request->getParameter('format', 'csv');

        // Get repository count
        $this->repositoryCount = $DB::table('repository')
            ->where('id', '!=', QubitRepository::ROOT_ID)
            ->count();

        // Handle export
        if ($request->isMethod('post')) {
            $limit = (int) $request->getParameter('limit', 0);

            $query = $DB::table('repository as r')
                ->join('actor_i18n as ai', 'r.id', '=', 'ai.id')
                ->leftJoin('repository_i18n as ri', function ($join) {
                    $join->on('r.id', '=', 'ri.id')->where('ri.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->leftJoin('contact_information as ci', 'r.id', '=', 'ci.actor_id')
                ->leftJoin('object as o', 'r.id', '=', 'o.id')
                ->where('ai.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->where('r.id', '!=', QubitRepository::ROOT_ID);

            $query->select([
                'r.id',
                'r.identifier',
                'ai.authorized_form_of_name',
                'ai.history',
                'ai.places',
                'ri.geocultural_context',
                'ri.collecting_policies',
                'ri.buildings',
                'ri.holdings',
                'ri.finding_aids',
                'ri.opening_times',
                'ri.access_conditions',
                'ri.disabled_access',
                'ri.research_services',
                'ri.reproduction_services',
                'ri.public_facilities',
                'ci.contact_person',
                'ci.street_address',
                'ci.country_code',
                'ci.postal_code',
                'ci.telephone',
                'ci.fax',
                'ci.email',
                'ci.website',
                'ci.latitude',
                'ci.longitude',
                'o.created_at',
                'o.updated_at',
            ]);

            $query->orderBy('ai.authorized_form_of_name');

            if ($limit > 0) {
                $query->limit($limit);
            }

            $repositories = $query->get();

            return $this->exportRepositoriesToCsv($repositories, $DB);
        }
    }

    /**
     * Export repositories to CSV
     */
    protected function exportRepositoriesToCsv($repositories, $DB)
    {
        $columns = [
            'legacyId', 'identifier', 'authorizedFormOfName', 'history', 'places',
            'geoculturalContext', 'collectingPolicies', 'buildings', 'holdings',
            'findingAids', 'openingTimes', 'accessConditions', 'disabledAccess',
            'researchServices', 'reproductionServices', 'publicFacilities',
            'contactPerson', 'streetAddress', 'countryCode',
            'postalCode', 'telephone', 'fax', 'email', 'website',
            'latitude', 'longitude', 'createdAt', 'updatedAt',
        ];

        $output = fopen('php://temp', 'r+');
        fputcsv($output, $columns);

        foreach ($repositories as $repo) {
            fputcsv($output, [
                $repo->id,
                $repo->identifier,
                $repo->authorized_form_of_name,
                $repo->history,
                $repo->places,
                $repo->geocultural_context,
                $repo->collecting_policies,
                $repo->buildings,
                $repo->holdings,
                $repo->finding_aids,
                $repo->opening_times,
                $repo->access_conditions,
                $repo->disabled_access,
                $repo->research_services,
                $repo->reproduction_services,
                $repo->public_facilities,
                $repo->contact_person,
                $repo->street_address,
                $repo->country_code,
                $repo->postal_code,
                $repo->telephone,
                $repo->fax,
                $repo->email,
                $repo->website,
                $repo->latitude,
                $repo->longitude,
                $repo->created_at,
                $repo->updated_at,
            ]);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        $filename = 'atom_repository_export_' . date('Y-m-d_His') . '.csv';
        $this->getResponse()->setContentType('text/csv');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->getResponse()->setContent($csv);

        return sfView::NONE;
    }

    // ─── Accession CSV Export ────────────────────────────────────────────

    /**
     * Accession CSV export page and download.
     */
    public function executeAccessionCsv($request)
    {
        $DB = \Illuminate\Database\Capsule\Manager::class;

        $this->format = 'accession_csv';
        $this->formatName = 'Accession CSV Export';

        // Get repositories for filter
        $this->repositories = $DB::table('repository')
            ->join('actor_i18n', 'repository.id', '=', 'actor_i18n.id')
            ->where('actor_i18n.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->select('repository.id', 'actor_i18n.authorized_form_of_name as name')
            ->get();

        // Total accession count for display
        $this->accessionCount = $DB::table('accession')->count();

        // Handle export
        if ($request->isMethod('post')) {
            return $this->processAccessionCsvExport($request);
        }
    }

    /**
     * Process accession CSV export.
     */
    protected function processAccessionCsvExport($request)
    {
        $pluginDir = sfConfig::get('sf_plugins_dir') . '/ahgExportPlugin';
        require_once $pluginDir . '/lib/Services/AccessionExportService.php';

        $svc = new \AhgExportPlugin\Services\AccessionExportService();

        $filters = [];

        $repoId = $request->getParameter('repository_id');
        if ($repoId) {
            $filters['repository_id'] = (int) $repoId;
        }

        $dateFrom = $request->getParameter('date_from');
        if ($dateFrom) {
            $filters['date_from'] = $dateFrom;
        }

        $dateTo = $request->getParameter('date_to');
        if ($dateTo) {
            $filters['date_to'] = $dateTo;
        }

        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $csv = $svc->exportCsv($filters, $culture);

        $filename = 'atom_accession_export_' . date('Y-m-d_His') . '.csv';
        $this->getResponse()->setContentType('text/csv');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->getResponse()->setContent($csv);

        return sfView::NONE;
    }
}
