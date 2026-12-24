<?php

require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiVisibility.php';
require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiAiExclusion.php';
require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiRights.php';
require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiDisclosure.php';
require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiOpenRic.php';
require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiCallLog.php';

use AtomFramework\Http\Controllers\AhgApiController;
class apiv2DescriptionsReadAction extends AhgApiController
{
    public function GET($request)
    {
        if (!$this->hasScope('read')) {
            return $this->error(403, 'Forbidden', 'Read scope required');
        }

        $slug = $request->getParameter('slug');
        if (empty($slug)) {
            return $this->error(400, 'Bad Request', 'Slug parameter required');
        }

        // /descriptions/:slug/iiif and /descriptions/:slug/ric arrive here with view or profile set by the route.
        $view = 'iiif' === $request->getParameter('view') ? 'iiif' : '';
        $openric = ApiOpenRic::wanted($request);
        $full = filter_var($request->getParameter('full', false), FILTER_VALIDATE_BOOLEAN) || $openric || $view;
        $endpoint = 'description'.($view ? '.iiif' : ($openric ? '.ric' : ($full ? '.full' : '')));

        // Hidden descriptions answer exactly like missing ones (ApiVisibility).
        if (!ApiVisibility::canSeeSlug((string) $slug, $this->getUser())) {
            ApiCallLog::record($this->apiKeyInfo, $endpoint, (string) $slug, 0, 404);

            return $this->error(404, 'Not Found', 'Description not found');
        }

        if ($full) {
            $result = $this->repository->getFullDescription($slug);
        } else {
            $result = $this->repository->getDescriptionBySlug($slug);
        }

        if (!$result) {
            return $this->error(404, 'Not Found', "Description '{$slug}' not found");
        }

        $staff = ApiVisibility::isStaff($this->getUser());

        // Rights and Local Contexts labels in force (ApiRights). If they cannot be
        // read, say so: a client must not take "unavailable" for "none apply", and
        // no file is given (ApiDisclosure fails closed on it).
        try {
            $rights = ApiRights::forObject((int) $result['id'], $staff);
        } catch (\Throwable $e) {
            error_log('api.rights_failed: '.$e->getMessage());
            $rights = ['rules' => [], 'labels' => [], 'unavailable' => true];
        }
        $decision = ApiDisclosure::rightsDecision($rights);
        $rights['use'] = $decision['use'];
        $rights['why'] = $decision['why'];

        if ($full) {
            $result = $this->limitFullToCaller($result, $rights);
        }

        if ($view) {
            return $this->iiif($request, $result);
        }

        // Custom fields (#202): staff keys see every field, other keys only the
        // fields marked visible to the public. Added before redaction, so the
        // privacy rules below apply to them too.
        if (class_exists('\\AtomFramework\\Services\\CustomFieldValues')) {
            $result['custom_fields'] = \AtomFramework\Services\CustomFieldValues::forObject(
                (int) $result['id'],
                'informationobject',
                !$staff
            );
        }

        $result['rights'] = $rights;

        // #130 refinement 2 - field-level redaction on the REST layer, using the
        // same authority as the web view so the two cannot drift. Both service
        // files must be required: the namespace is not autoloaded here, and a
        // missing require surfaces as a fatal that silently disables redaction.
        $dir = sfConfig::get('sf_plugins_dir') . '/ahgPrivacyPlugin/lib/Service/';
        require_once $dir . 'RedactionAccess.php';
        require_once $dir . 'PrivacyRedactionService.php';

        if (!\ahgPrivacyPlugin\Service\RedactionAccess::apiMaySeeUnredacted($this->getUser(), $this->hasScope('admin'))) {
            $result = (new \ahgPrivacyPlugin\Service\PrivacyRedactionService())->redactPayload($result);
        }

        // Excluded from AI processing (catalogue#334): basic details only.
        if (\ApiAiExclusion::isExcluded((int) $result['id'])) {
            $result = \ApiAiExclusion::withhold($result);
        }

        ApiCallLog::record($this->apiKeyInfo, $endpoint, (string) $slug, 1);

        if ($openric) {
            return ApiOpenRic::respond($this, ApiOpenRic::record(
                $result,
                ApiOpenRic::base($request),
                \AtomExtensions\Helpers\CultureHelper::getCulture(),
                $this->visibleChildren((int) $result['id'])
            ));
        }

        return $this->success($result);
    }

    /**
     * GET /api/v2/descriptions/:slug/iiif - the address of the record's IIIF
     * manifest, given only when the caller may see the record and its files
     * (ApiDisclosure). A record whose files are withheld gets no address, only
     * the reason, so a client cannot pass the manifest on.
     */
    private function iiif($request, array $result)
    {
        // A manifest serves the reference image, so a thumbnail alone is not enough
        // (an embargo on the files may still allow the thumbnail).
        $files = array_values(array_filter((array) $result['digital_objects'], fn ($o) => (bool) $o['reference_url']));
        $withheld = $result['files_withheld'] ?? null;
        if (null === $withheld && !$files && [] !== (array) $result['digital_objects']) {
            $withheld = 'you may not view this record\'s images';
        }
        $served = false;
        try {
            $served = \sfContext::getInstance()->getRouting()->hasRouteName('iiif_manifest');
        } catch (\Throwable $e) {
        }

        $out = ['slug' => $result['slug'], 'images' => count($files), 'manifest' => null, 'manifest_v2' => null,
            'withheld' => null !== $withheld && [] !== (array) $result['digital_objects'], 'why' => null];
        if ($out['withheld']) {
            $out['why'] = $withheld;
        } elseif (!$files) {
            $out['note'] = 'This record has no images you may view.';
        } elseif (!$served) {
            $out['note'] = 'This catalogue does not publish IIIF manifests.';
        } else {
            $base = ApiOpenRic::base($request).'/iiif/manifest/'.rawurlencode((string) $result['slug']);
            $out['manifest'] = $base;
            $out['manifest_v2'] = $base.'?format=2';
        }

        ApiCallLog::record($this->apiKeyInfo, 'description.iiif', (string) $result['slug'], $out['manifest'] ? 1 : 0);

        return $this->success($out);
    }

    /** The children this caller may see, in archival order (OpenRiC profile only). */
    private function visibleChildren(int $id): array
    {
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $query = \Illuminate\Database\Capsule\Manager::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', fn ($j) => $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', $culture))
            ->leftJoin('slug', 'slug.object_id', '=', 'io.id')
            ->leftJoin('term_i18n as lod', fn ($j) => $j->on('lod.id', '=', 'io.level_of_description_id')->where('lod.culture', '=', $culture))
            ->where('io.parent_id', $id);
        ApiVisibility::applyToQuery($query, $this->getUser());

        // ponytail: capped at 500; a parent with more children is paged through /descriptions?parent=.
        return array_map(fn ($r) => (array) $r, $query->orderBy('io.lft')->limit(500)
            ->get(['slug.slug', 'ioi.title', 'io.identifier', 'lod.name as level_of_description'])->all());
    }

    /**
     * The full read listed every ancestor and counted every child, hidden or
     * not, so a published record under a draft or embargoed parent gave away the
     * parent's title. Its file links were unusable ("/uploads/" doubled, no file
     * name) and offered the master to any key. Now: only ancestors, children and
     * names the caller may see, and each file only where ApiDisclosure allows it:
     * rights and Local Contexts labels, embargo, and AtoM's own readMaster,
     * readReference and readThumbnail checks (#218, GLAM MCP).
     */
    private function limitFullToCaller(array $result, array $rights): array
    {
        $user = $this->getUser();

        $result['hierarchy'] = array_values(array_filter(
            (array) ($result['hierarchy'] ?? []),
            fn ($a) => !empty($a['slug']) && ApiVisibility::canSeeSlug((string) $a['slug'], $user)
        ));

        $children = \Illuminate\Database\Capsule\Manager::table('information_object as io')
            ->where('io.parent_id', (int) $result['id']);
        ApiVisibility::applyToQuery($children, $user);
        $result['children_count'] = $children->count();

        // Authority records held back from the public (ahgActorManagePlugin) are
        // not named on the description either, except to staff.
        if (!ApiVisibility::isStaff($user) && class_exists('\\AhgActorManage\\Services\\ActorVisibilityService')) {
            $hiddenActors = array_flip(\AhgActorManage\Services\ActorVisibilityService::getHiddenActorIds());
            $result['names'] = array_values(array_filter((array) ($result['names'] ?? []), fn ($n) => !isset($hiddenActors[(int) ($n['id'] ?? 0)])));
        }

        $may = ApiDisclosure::forDescription((int) $result['id'], $rights, $user);
        $files = [];
        foreach ((array) ($result['digital_objects'] ?? []) as $do) {
            $rows = \Illuminate\Database\Capsule\Manager::table('digital_object')
                ->where('id', (int) $do['id'])->orWhere('parent_id', (int) $do['id'])
                ->get(['usage_id', 'path', 'name'])->keyBy('usage_id');
            $url = function (int $usage, bool $allowed) use ($rows) {
                $row = $rows[$usage] ?? null;

                return $allowed && $row && $row->path ? $row->path.$row->name : null;
            };
            $master = $url(\QubitTerm::MASTER_ID, $may['master']);
            $files[] = [
                'id' => $do['id'],
                'name' => $master ? $do['name'] : null,
                'mime_type' => $do['mime_type'],
                'byte_size' => $master ? $do['byte_size'] : null,
                'checksum' => $master ? $do['checksum'] : null,
                'thumbnail_url' => $url(\QubitTerm::THUMBNAIL_ID, $may['thumbnail']),
                'reference_url' => $url(\QubitTerm::REFERENCE_ID, $may['reference']),
                'master_url' => $master,
            ];
        }
        $result['digital_objects'] = $files;
        $result['files_withheld'] = $files ? $may['withheld'] : null;

        $result['provenance'] = $this->provenanceFor((int) $result['id'], ApiVisibility::isStaff($user));

        return $result;
    }

    /**
     * The record's provenance chain (ahgProvenancePlugin), when it is marked public
     * or the caller is staff, as the record page shows it. Sale prices and auction
     * details only for staff.
     */
    private function provenanceFor(int $objectId, bool $staff): ?array
    {
        $db = \Illuminate\Database\Capsule\Manager::class;
        try {
            $rec = $db::table('provenance_record')->where('information_object_id', $objectId)->first();
        } catch (\Throwable $e) {
            return null; // provenance plugin not installed
        }
        if (!$rec || (!$rec->is_public && !$staff)) {
            return null;
        }
        $summary = $db::table('provenance_record_i18n')->where('id', $rec->id)
            ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())->value('provenance_summary');
        $entries = [];
        foreach ($db::table('provenance_entry')->where('information_object_id', $objectId)->orderBy('sequence')->get() as $e) {
            $row = [
                'sequence' => (int) $e->sequence,
                'owner' => $e->owner_name, 'owner_type' => $e->owner_type, 'location' => $e->owner_location,
                'from' => trim(($e->start_date_qualifier ? $e->start_date_qualifier.' ' : '').$e->start_date) ?: null,
                'to' => trim(($e->end_date_qualifier ? $e->end_date_qualifier.' ' : '').$e->end_date) ?: null,
                'transfer' => $e->transfer_type, 'transfer_details' => $e->transfer_details,
                'certainty' => $e->certainty, 'sources' => $e->sources,
                'is_gap' => (bool) $e->is_gap, 'gap_explanation' => $e->gap_explanation,
            ];
            if ($staff) {
                $row += ['sale_price' => $e->sale_price, 'sale_currency' => $e->sale_currency, 'auction_house' => $e->auction_house, 'auction_lot' => $e->auction_lot];
            }
            $entries[] = $row;
        }

        // Events recorded on the provenance screen (ahgProvenancePlugin): transfers
        // between agents, each with its own public flag. The museum (CCO) screen
        // writes the owner chain above instead; a record may have either or both.
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $events = [];
        $q = $db::table('provenance_event as e')
            ->leftJoin('provenance_agent as fa', 'fa.id', '=', 'e.from_agent_id')
            ->leftJoin('provenance_agent as ta', 'ta.id', '=', 'e.to_agent_id')
            ->leftJoin('provenance_event_i18n as ei', function ($j) use ($culture) {
                $j->on('ei.id', '=', 'e.id')->where('ei.culture', '=', $culture);
            })
            ->where('e.provenance_record_id', $rec->id)
            ->orderBy('e.sequence_number')->orderBy('e.sort_order')->orderBy('e.event_date_start')
            ->select('e.*', 'fa.name as from_name', 'ta.name as to_name', 'ei.event_description', 'ei.evidence_description as evidence_i18n', 'ei.source_reference as source_i18n');
        if (!$staff) {
            $q->where('e.is_public', 1);
        }
        foreach ($q->get() as $e) {
            $date = $e->event_date_text ?: trim(($e->event_date_start ?: $e->event_date ?: '').($e->event_date_end && $e->event_date_end !== $e->event_date_start ? ' - '.$e->event_date_end : ''));
            $row = [
                'type' => $e->event_type, 'date' => $date ?: null, 'date_certainty' => $e->date_certainty,
                'from' => $e->from_name, 'to' => $e->to_name,
                'place' => implode(', ', array_filter([$e->event_location, $e->event_city, $e->event_country])) ?: null,
                'description' => $e->event_description, 'certainty' => $e->certainty,
                'evidence' => trim(($e->evidence_type ? $e->evidence_type.': ' : '').($e->evidence_i18n ?: $e->evidence_description)) ?: null,
                'source' => $e->source_i18n ?: $e->source_reference,
            ];
            if ($staff) {
                $row += ['price' => $e->price, 'currency' => $e->currency, 'sale_reference' => $e->sale_reference, 'notes' => $e->notes];
            }
            $events[] = $row;
        }

        return [
            'summary' => $summary, 'current_status' => $rec->current_status, 'acquisition_type' => $rec->acquisition_type,
            'certainty' => $rec->certainty_level, 'has_gaps' => (bool) $rec->has_gaps, 'is_complete' => (bool) $rec->is_complete,
            'entries' => $entries,
            'events' => $events,
        ];
    }
}
