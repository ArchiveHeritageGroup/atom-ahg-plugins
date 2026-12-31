<?php

namespace AhgNARSSA\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Disposal manifests: due list -> manifest -> NARSSA reply per item ->
 * disposal of approved items -> stub.
 *
 * The record is stripped, never deleted, so links and the hierarchy stay whole.
 * Every step is safe to run again: a failed item keeps its stub as "incomplete"
 * with the list of files still to remove.
 */
class DisposalService
{
    public const DECISIONS = ['approved', 'refused', 'retained'];
    public const METHODS = ['secure_wipe', 'shredding', 'incineration', 'pulping', 'transfer', 'other'];
    /** What disposal does with an item whose files lie on shared storage. */
    public const SHARED_MODES = ['refuse', 'handoff'];

    /** Rows holding the record's content, removed on disposal: table => key column. */
    private const CONTENT_IO = [
        'information_object_version' => 'information_object_id',
        'ahg_iiif_annotation' => 'information_object_id',
        'ai_iiif_extraction' => 'information_object_id',
        'ahg_donut_extraction' => 'information_object_id',
        'ahg_ai_condition_assessment' => 'information_object_id',
        'ahg_pii_scan_report' => 'information_object_id',
        'ahg_embedded_metadata' => 'information_object_id',
        'ahg_ner_entity' => 'object_id',
        'ahg_ner_extraction' => 'object_id',
        'ahg_ai_suggestion' => 'object_id',
        'ahg_description_suggestion' => 'object_id',
        'ahg_spellcheck_result' => 'object_id',
        'ahg_translation_draft' => 'object_id',
        'ahg_catalog_draft' => 'object_id',
        'ahg_form_draft' => 'object_id',
        'ahg_pageindex_tree' => 'object_id',
        'ahg_io_dacs' => 'information_object_id',
        'ahg_io_mods' => 'information_object_id',
        'ahg_io_rad' => 'information_object_id',
        'museum_metadata' => 'object_id',
        'library_item' => 'information_object_id',
        'dam_iptc_metadata' => 'object_id',
        'custom_field_value' => 'object_id',
        'iiif_manifest_cache' => 'object_id',
        'iiif_annotation' => 'object_id',
        'information_object_title_sort' => 'object_id',
        'information_object_share_token' => 'information_object_id',
        'heritage_entity_cache' => 'object_id',
    ];
    private const CONTENT_DO = [
        'iiif_ocr_text', 'iiif_ai_extract', 'iiif_office_preview', 'media_transcription', 'media_metadata',
        'media_derivatives', 'media_snippets', 'media_audio_description', 'ahg_media_transcription',
        'ahg_embedded_metadata', 'digital_object_metadata', 'digital_object_faces', 'ahg_pii_finding_embedded',
        'privacy_redaction_cache', 'image_alt_text', 'object_image_ar',
    ];
    /** Columns naming further files made from the record's files. */
    private const FILE_COLUMNS = [
        'iiif_office_preview' => ['pdf_path'],
        'media_derivatives' => ['path'],
        'media_transcription' => ['vtt_path', 'srt_path', 'txt_path'],
        'privacy_redaction_cache' => ['redacted_path'],
    ];

    private array $tables = [];

    // ---- due list --------------------------------------------------

    /** Records past retention: no hold, not permanent, not on an open manifest, not already a stub. */
    public function due(int $limit = 500): array
    {
        if (!$this->has('retention_assignment')) {
            throw new \RuntimeException('The retention tables are missing. Run the ahgExtendedRightsPlugin retention migration');
        }
        $q = DB::table('retention_assignment as ra')
            ->join('retention_schedule as rs', 'rs.id', '=', 'ra.retention_schedule_id')
            ->join('information_object as io', 'io.id', '=', 'ra.information_object_id')
            ->leftJoin('information_object_i18n as i', function ($j) {
                $j->on('i.id', '=', 'io.id')->on('i.culture', '=', 'io.source_culture');
            })
            ->where('rs.is_active', 1)
            ->whereIn('rs.disposal_action', ['destroy', 'transfer_narssa', 'transfer_other', 'review'])
            ->where('ra.calculated_disposal_due', '<=', date('Y-m-d'));
        $this->excludeHandled($q, 'io.id');

        $holds = $this->heldRecords();

        return $q->orderBy('ra.calculated_disposal_due')->orderBy('io.id')->limit($limit)
            ->select('io.id', 'io.identifier', 'io.lft', 'io.rgt', 'i.title', 'rs.code', 'rs.disposal_action', 'ra.calculated_disposal_due as due')
            ->get()
            ->filter(fn ($r) => !$this->held($r, $holds))
            ->values()->all();
    }

    private function excludeHandled($q, string $col): void
    {
        $q->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('narssa_disposal_stub as ns')->whereColumn('ns.information_object_id', $col))
            ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('narssa_manifest_item as ni')
                ->join('narssa_manifest as nm', 'nm.id', '=', 'ni.manifest_id')
                ->whereColumn('ni.information_object_id', $col)
                ->where(fn ($w) => $w->whereIn('nm.status', ['draft', 'submitted'])
                    ->orWhere(fn ($x) => $x->where('nm.status', 'replied')->whereIn('ni.decision', ['pending', 'approved']))
                    ->orWhere('ni.decision', 'retained')));
    }

    /** A legal hold (Integrity or donor agreement) on the record, on anything above it or on anything below it. */
    public function held(object $io, ?array $holds = null): bool
    {
        foreach ($holds ?? $this->heldRecords() as $h) {
            if (($h->lft <= $io->lft && $h->rgt >= $io->rgt) || ($h->lft >= $io->lft && $h->rgt <= $io->rgt)) {
                return true;
            }
        }

        return false;
    }

    /** Disposal reads this again for each item, so a hold placed while it runs still counts. */
    private function heldRecords(): array
    {
        $ids = $this->has('integrity_legal_hold') ? DB::table('integrity_legal_hold')->where('status', 'active')->pluck('information_object_id')->all() : [];
        if ($this->has('donor_agreement') && $this->has('donor_agreement_restriction')) {
            $today = date('Y-m-d');
            $q = DB::table('donor_agreement_restriction as r')->where('r.restriction_type', 'legal_hold')
                ->where(fn ($w) => $w->whereNull('r.start_date')->orWhere('r.start_date', '<=', $today))
                ->where(fn ($w) => $w->whereNull('r.end_date')->orWhere('r.end_date', '>=', $today));
            if (DB::connection()->getSchemaBuilder()->hasColumn('donor_agreement_restriction', 'is_active')) {
                $q->where('r.is_active', 1);
            }
            if ($agreements = $q->pluck('r.donor_agreement_id')->all()) {
                $ids = array_merge($ids, DB::table('donor_agreement')->whereIn('id', $agreements)->whereNotNull('information_object_id')->pluck('information_object_id')->all());
                if ($this->has('donor_agreement_record')) {
                    $ids = array_merge($ids, DB::table('donor_agreement_record')->whereIn('agreement_id', $agreements)->pluck('information_object_id')->all());
                }
                if ($this->has('object_rights_holder')) {
                    $ids = array_merge($ids, DB::table('object_rights_holder as o')->join('donor_agreement as d', 'd.donor_id', '=', 'o.donor_id')->whereIn('d.id', $agreements)->pluck('o.object_id')->all());
                }
            }
        }

        return $ids ? DB::table('information_object')->whereIn('id', array_unique($ids))->get(['id', 'lft', 'rgt'])->all() : [];
    }

    // ---- manifest --------------------------------------------------

    public function createManifest(string $title, string $action, array $ioIds, int $userId, bool $withChildren = false): int
    {
        if (!in_array($action, ['destroy', 'transfer'], true)) {
            throw new \InvalidArgumentException('Unknown disposal type');
        }
        $ioIds = array_values(array_unique(array_filter(array_map('intval', $ioIds), fn ($i) => $i > 1)));
        if (!$ioIds) {
            throw new \InvalidArgumentException('Select at least one record');
        }

        return DB::connection()->transaction(function () use ($title, $action, $ioIds, $userId, $withChildren) {
            $due = [];
            foreach ($this->due(100000) as $r) {
                $due[$r->id] = $r;
            }
            $year = date('Y');
            $last = DB::table('narssa_manifest')->where('manifest_number', 'LIKE', "DM-{$year}-%")->lockForUpdate()->max('manifest_number');
            $number = sprintf('DM-%s-%04d', $year, $last ? ((int) substr($last, -4)) + 1 : 1);
            $id = (int) DB::table('narssa_manifest')->insertGetId([
                'manifest_number' => $number,
                'title' => '' !== trim($title) ? mb_substr(trim($title), 0, 255) : $number,
                'action_type' => $action, 'created_by' => $userId,
            ]);
            $wanted = [];
            foreach ($ioIds as $io) {
                if (!isset($due[$io])) {
                    throw new \RuntimeException("Record {$io} is not due for disposal");
                }
                $isTransfer = 0 === strpos($due[$io]->disposal_action, 'transfer');
                if ('review' !== $due[$io]->disposal_action && $isTransfer !== ('transfer' === $action)) {
                    throw new \RuntimeException("Record {$io} has a different disposal action ({$due[$io]->disposal_action})");
                }
                $wanted[$io] = $due[$io];
                if ($withChildren) {
                    $holds = $this->heldRecords();
                    $kids = DB::table('information_object as io')->where('io.lft', '>', $due[$io]->lft)->where('io.rgt', '<', $due[$io]->rgt);
                    $this->excludeHandled($kids, 'io.id');
                    foreach ($kids->select('io.id', 'io.identifier', 'io.lft', 'io.rgt', 'io.source_culture')->get() as $k) {
                        // A lower level with its own later or permanent retention must not ride along.
                        $own = DB::table('retention_assignment')->where('information_object_id', $k->id)->exists();
                        if (($own && !isset($due[$k->id])) || $this->held($k, $holds)) {
                            throw new \RuntimeException("Record {$k->id} below {$io} is not due or is under a legal hold");
                        }
                        $wanted[$k->id] = $due[$k->id] ?? (object) ['id' => $k->id, 'code' => $due[$io]->code, 'due' => $due[$io]->due];
                    }
                }
            }
            foreach ($wanted as $io => $r) {
                DB::table('narssa_manifest_item')->insert(['manifest_id' => $id, 'information_object_id' => $io,
                    'schedule_code' => $r->code, 'disposal_due' => $r->due] + $this->snapshot($io));
            }
            $this->audit('narssa_manifest_created', $id, $userId, ['number' => $number, 'items' => count($wanted)]);

            return $id;
        });
    }

    private function snapshot(int $io): array
    {
        $r = DB::table('information_object as io')->leftJoin('information_object_i18n as i', function ($j) {
            $j->on('i.id', '=', 'io.id')->on('i.culture', '=', 'io.source_culture');
        })->where('io.id', $io)->first(['io.identifier', 'i.title']);
        $dates = DB::table('event as e')->leftJoin('event_i18n as ei', function ($j) {
            $j->on('ei.id', '=', 'e.id')->on('ei.culture', '=', 'e.source_culture');
        })->where('e.object_id', $io)->get(['ei.date', 'e.start_date', 'e.end_date'])
            ->map(fn ($e) => $e->date ?: trim(($e->start_date ?? '').' - '.($e->end_date ?? ''), ' -'))->filter()->unique()->implode('; ');
        $files = $this->digitalObjects($io);

        return ['reference' => $r->identifier ?? null, 'title' => $r->title ?? null, 'dates' => mb_substr($dates, 0, 255),
            'file_count' => count(array_filter($files, fn ($f) => null !== $f->object_id)),
            'file_bytes' => array_sum(array_map(fn ($f) => (int) $f->byte_size, $files))];
    }

    private function digitalObjects(int $io): array
    {
        $masters = DB::table('digital_object')->where('object_id', $io)->get()->all();
        $ids = array_map(fn ($m) => $m->id, $masters);
        $all = $masters;
        while ($ids) {
            $kids = DB::table('digital_object')->whereIn('parent_id', $ids)->whereNotIn('id', array_map(fn ($a) => $a->id, $all))->get()->all();
            $all = array_merge($all, $kids);
            $ids = array_map(fn ($k) => $k->id, $kids);
        }

        return $all;
    }

    public function manifests(): array
    {
        return DB::table('narssa_manifest as m')->orderByDesc('m.id')->select('m.*',
            DB::raw('(SELECT COUNT(*) FROM narssa_manifest_item i WHERE i.manifest_id=m.id) items'),
            DB::raw("(SELECT COUNT(*) FROM narssa_manifest_item i WHERE i.manifest_id=m.id AND i.decision='approved') approved"),
            DB::raw("(SELECT COUNT(*) FROM narssa_manifest_item i WHERE i.manifest_id=m.id AND i.disposal_status='disposed') disposed"))->get()->all();
    }

    public function manifest(int $id): object
    {
        $m = DB::table('narssa_manifest')->where('id', $id)->first();
        if (!$m) {
            throw new \RuntimeException('Manifest not found');
        }

        return $m;
    }

    public function items(int $id): array
    {
        return DB::table('narssa_manifest_item')->where('manifest_id', $id)->orderBy('id')->get()->all();
    }

    private function inStatus(int $id, array $allowed): object
    {
        $m = DB::table('narssa_manifest')->where('id', $id)->lockForUpdate()->first();
        if (!$m || !in_array($m->status, $allowed, true)) {
            throw new \RuntimeException('This step is not available for the manifest in its current status');
        }

        return $m;
    }

    public function removeItem(int $id, int $itemId, int $userId): void
    {
        DB::connection()->transaction(function () use ($id, $itemId, $userId) {
            $this->inStatus($id, ['draft']);
            DB::table('narssa_manifest_item')->where('manifest_id', $id)->where('id', $itemId)->delete();
            $this->audit('narssa_manifest_item_removed', $id, $userId, ['item' => $itemId]);
        });
    }

    public function cancel(int $id, int $userId): void
    {
        DB::connection()->transaction(function () use ($id, $userId) {
            $this->inStatus($id, ['draft', 'submitted']);
            DB::table('narssa_manifest')->where('id', $id)->update(['status' => 'cancelled', 'closed_at' => date('Y-m-d H:i:s')]);
            $this->audit('narssa_manifest_cancelled', $id, $userId);
        });
    }

    /** Locks the list; the hash proves the list NARSSA saw is the list disposed of. */
    public function submit(int $id, int $userId): void
    {
        DB::connection()->transaction(function () use ($id, $userId) {
            $this->inStatus($id, ['draft']);
            if (!$this->items($id)) {
                throw new \RuntimeException('The manifest is empty');
            }
            DB::table('narssa_manifest')->where('id', $id)->update(['status' => 'submitted', 'list_sha256' => $this->listHash($id),
                'submitted_by' => $userId, 'submitted_at' => date('Y-m-d H:i:s')]);
            $this->audit('narssa_manifest_submitted', $id, $userId, ['sha256' => $this->listHash($id)]);
        });
    }

    public function listHash(int $id): string
    {
        $rows = array_map(fn ($i) => [$i->information_object_id, $i->reference, $i->title, $i->dates, $i->schedule_code], $this->items($id));

        return hash('sha256', json_encode($rows));
    }

    /** @param array $decisions item id => ['decision' => ..., 'reason' => ...] */
    public function recordReply(int $id, string $authority, string $date, array $decisions, int $userId, ?array $letter = null): void
    {
        $authority = trim($authority);
        DB::connection()->transaction(function () use ($id, $authority, $date, $decisions, $userId, $letter) {
            $this->inStatus($id, ['submitted']);
            $approved = 0;
            foreach ($this->items($id) as $item) {
                $d = $decisions[$item->id]['decision'] ?? '';
                $reason = trim($decisions[$item->id]['reason'] ?? '');
                if (!in_array($d, self::DECISIONS, true)) {
                    throw new \RuntimeException('Give a decision for every item');
                }
                if ('approved' !== $d && '' === $reason) {
                    throw new \RuntimeException('Give a reason for every item that was not approved');
                }
                $approved += 'approved' === $d ? 1 : 0;
                DB::table('narssa_manifest_item')->where('id', $item->id)->update(['decision' => $d, 'decision_reason' => $reason ?: null]);
            }
            if ($approved) {
                if ('' === $authority || mb_strlen($authority) > 100) {
                    throw new \RuntimeException('Enter the disposal authority number');
                }
                $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if (!$t || $t->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
                    throw new \RuntimeException('Enter the date of the disposal authority');
                }
            }
            DB::table('narssa_manifest')->where('id', $id)->update([
                'status' => $approved ? 'replied' : 'closed', 'closed_at' => $approved ? null : date('Y-m-d H:i:s'),
                'authority_number' => $approved ? $authority : null, 'authority_date' => $approved ? $date : null,
                'letter_path' => $letter['path'] ?? null, 'letter_sha256' => $letter['sha256'] ?? null,
                'replied_by' => $userId, 'replied_at' => date('Y-m-d H:i:s'),
            ]);
            $this->audit('narssa_manifest_replied', $id, $userId, ['authority' => $authority, 'approved' => $approved]);
        });
    }

    /** Package for NARSSA: items on a transfer manifest that were not refused or already disposed of. */
    public function buildPackage(int $id, int $userId): array
    {
        $m = $this->manifest($id);
        if ('transfer' !== $m->action_type || !in_array($m->status, ['submitted', 'replied'], true)) {
            throw new \RuntimeException('A package can be built for a submitted transfer manifest');
        }
        $ids = DB::table('narssa_manifest_item')->where('manifest_id', $id)->whereIn('decision', ['pending', 'approved'])
            ->where('disposal_status', '!=', 'disposed')->pluck('information_object_id')->all();
        require_once __DIR__.'/TransferPackageService.php';

        return (new TransferPackageService())->build($ids, $userId, $m->manifest_number.' '.$m->title);
    }

    // ---- disposal --------------------------------------------------

    /** Why disposal cannot start, or null. */
    public function blocked(object $m, int $userId): ?string
    {
        if ('replied' !== $m->status || !$m->authority_number) {
            return 'NARSSA\'s reply and authority number have not been recorded';
        }
        if ($userId < 1 || (int) $m->replied_by === $userId || (int) $m->submitted_by === $userId) {
            return 'A different administrator must dispose of the items: you submitted the manifest or recorded the reply';
        }
        if ($m->list_sha256 !== $this->listHash((int) $m->id)) {
            return 'The item list has changed since it was submitted';
        }
        if ($this->sharedStorage() && !$this->sharedAllowed() && !$this->sharedPaths()) {
            return 'Files are on storage outside this AtoM. In Settings, list the shared storage paths (files there are refused item by item), or confirm that no other system uses these files';
        }

        return null;
    }

    /** Shared storage paths from Settings: files under them are never deleted. */
    public function sharedPaths(): array
    {
        return self::parsePaths((string) \AtomExtensions\Services\AhgSettingsService::get('narssa_shared_storage_paths', ''));
    }

    /** refuse (the default) or handoff: the shared-storage owner confirms the files before they are deleted. */
    public function sharedMode(): string
    {
        return self::mode((string) \AtomExtensions\Services\AhgSettingsService::get('narssa_shared_storage_mode', 'refuse'));
    }

    /** Anything but "handoff" means refuse, so a missing or mistyped setting fails safe. */
    public static function mode(string $raw): string
    {
        return 'handoff' === trim($raw) ? 'handoff' : 'refuse';
    }

    /** The user an administrator named as owner of the shared storage, or 0. */
    public function sharedOwner(): int
    {
        return max(0, (int) \AtomExtensions\Services\AhgSettingsService::get('narssa_shared_storage_owner', '0'));
    }

    /** Only the named owner confirms or declines; being an administrator does not count. */
    public static function mayConfirm(int $userId, int $ownerId): bool
    {
        return $ownerId > 0 && $userId === $ownerId;
    }

    /**
     * Real path, SHA-256 and size of each file, read from disk now. A listed file
     * that is not there is kept with a null checksum, so its later return counts
     * as a change. Sorted by real path, so the same files always give the same list.
     */
    public static function hashFiles(array $files): array
    {
        $out = [];
        foreach ($files as $f) {
            $file = (string) ($f['file'] ?? '');
            if ('' === $file) {
                continue;
            }
            $real = self::resolve($file);
            clearstatcache(true, $real);
            $there = is_file($real);
            $out[$real] = ['file' => $file, 'real' => $real, 'sha256' => $there ? hash_file('sha256', $real) : null, 'bytes' => $there ? filesize($real) : null];
        }
        ksort($out);

        return array_values($out);
    }

    /**
     * Why the files now differ from the confirmed ones (changed, added, missing), or
     * null when they match. $missingOk is for a run that already began deleting.
     */
    public static function filesChanged(array $confirmed, array $current, bool $missingOk = false): ?string
    {
        $was = array_column($confirmed, null, 'real');
        $now = array_column($current, null, 'real');
        $why = [];
        foreach ($was as $real => $f) {
            if (!isset($now[$real]) || (null !== $f['sha256'] && null === $now[$real]['sha256'])) {
                if (!$missingOk) {
                    $why[] = 'missing: '.$real;
                }
            } elseif ($now[$real]['sha256'] !== $f['sha256']) {
                $why[] = (null === $f['sha256'] ? 'added: ' : 'changed: ').$real;
            }
        }
        foreach (array_diff_key($now, $was) as $real => $f) {
            $why[] = 'added: '.$real;
        }

        return $why ? implode('; ', $why) : null;
    }

    /** Ties a confirmation to the exact list the owner was shown. */
    public static function digest(array $hashed): string
    {
        return hash('sha256', json_encode($hashed));
    }

    /** One absolute path per line; anything else is ignored. Resolved, so a symlinked uploads folder matches its target. */
    public static function parsePaths(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/', $raw) as $p) {
            $p = trim($p);
            if ('' !== $p && '/' === $p[0] && false === strpos($p, "\0")) {
                $out[] = rtrim(realpath($p) ?: $p, '/');
            }
        }

        return array_values(array_unique(array_filter($out)));
    }

    /** The files (as listed) that lie under one of the shared paths. */
    public static function onShared(array $files, array $paths): array
    {
        $hit = [];
        foreach ($files as $f) {
            $file = (string) ($f['file'] ?? '');
            $real = self::resolve($file);
            foreach ($paths as $p) {
                if ('' !== $file && ($real === $p || 0 === strpos($real, $p.'/'))) {
                    $hit[] = $file;

                    break;
                }
            }
        }

        return array_values(array_unique($hit));
    }

    /** Real path of a file, or of its folder when the file is already gone. */
    private static function resolve(string $file): string
    {
        if ($r = realpath($file)) {
            return $r;
        }
        $dir = realpath(dirname($file));

        return $dir ? $dir.'/'.basename($file) : $file;
    }

    private static function nameFiles(array $files): string
    {
        $shown = array_slice($files, 0, 10);

        return implode(', ', $shown).(count($files) > 10 ? ' and '.(count($files) - 10).' more' : '');
    }

    /** Approved items not yet disposed of whose files lie on shared storage: item id => files. */
    public function refusals(int $id): array
    {
        $paths = $this->sharedPaths();
        if (!$paths) {
            return [];
        }
        $out = [];
        foreach ($this->items($id) as $i) {
            if ('approved' === $i->decision && 'disposed' !== $i->disposal_status && ($hit = self::onShared($this->fileList((int) $i->information_object_id), $paths))) {
                $out[$i->id] = $hit;
            }
        }

        return $out;
    }

    /**
     * Every file disposal would delete, item by item: the hand-off list for the
     * owner of shared storage. Items refused or already disposed of are left out.
     */
    public function deletionList(int $id): array
    {
        $paths = $this->sharedPaths();
        $rows = [];
        foreach ($this->items($id) as $n => $i) {
            if (in_array($i->decision, ['refused', 'retained'], true) || 'disposed' === $i->disposal_status) {
                continue;
            }
            foreach ($this->fileList((int) $i->information_object_id) as $f) {
                $rows[] = [$n + 1, $i->reference, $i->title, $f['file'], self::resolve($f['file']), $f['checksum'] ?? '', $f['bytes'],
                    self::onShared([$f], $paths) ? 'yes' : 'no'];
            }
        }

        return $rows;
    }

    /** The disposal certificate: the manifest, and each completed stub with who disposed of it. */
    public function certificate(int $id): array
    {
        $m = $this->manifest($id);
        $q = DB::table('narssa_disposal_stub as s')->leftJoin('user as u', 'u.id', '=', 's.disposed_by')
            ->where('s.manifest_id', $id)->where('s.status', 'complete')->orderBy('s.id');
        $cols = ['s.*', 'u.username'];
        if ($this->has('narssa_disposal_handoff')) {
            // Hand-off items: who confirmed the shared files, and when.
            $q->leftJoin('narssa_disposal_handoff as h', fn ($j) => $j->on('h.manifest_item_id', '=', 's.manifest_item_id')->where('h.status', '=', 'confirmed'))
                ->leftJoin('user as hu', 'hu.id', '=', 'h.decided_by');
            $cols = array_merge($cols, ['hu.username as handoff_by', 'h.decided_at as handoff_at']);
        }
        $stubs = $q->get($cols)->all();
        if (!$stubs) {
            throw new \RuntimeException('No item on this manifest has been disposed of yet');
        }
        $names = DB::table('user')->whereIn('id', array_filter([(int) $m->submitted_by, (int) $m->replied_by]))->pluck('username', 'id')->all();

        return ['m' => $m, 'stubs' => $stubs, 'submitted_by' => $names[$m->submitted_by] ?? '', 'replied_by' => $names[$m->replied_by] ?? ''];
    }

    public function sharedStorage(): bool
    {
        $real = realpath(\sfConfig::get('sf_upload_dir').'/r');

        return $real && 0 !== strpos($real.'/', rtrim(realpath(\sfConfig::get('sf_root_dir')), '/').'/');
    }

    public function sharedAllowed(): bool
    {
        return \AtomExtensions\Services\AhgSettingsService::getBool('narssa_shared_storage_confirmed', false);
    }

    /** @return array{disposed:int, failed:int, awaiting:int} */
    public function dispose(int $id, array $opt, int $userId): array
    {
        $m = $this->manifest($id);
        if ($why = $this->blocked($m, $userId)) {
            throw new \RuntimeException($why);
        }
        if (!in_array($opt['method'] ?? '', self::METHODS, true)) {
            throw new \RuntimeException('Choose the disposal method');
        }
        if (('transfer' === $m->action_type) !== ('transfer' === $opt['method'])) {
            throw new \RuntimeException('The disposal method does not match the manifest type');
        }
        if ('transfer' === $m->action_type && empty($opt['received'])) {
            throw new \RuntimeException('Confirm that NARSSA has received and checked the transfer');
        }
        $items = DB::table('narssa_manifest_item as i')->leftJoin('information_object as io', 'io.id', '=', 'i.information_object_id')
            ->where('i.manifest_id', $id)->where('i.decision', 'approved')->whereIn('i.disposal_status', ['none', 'failed', 'working'])
            ->orderByDesc('io.lft')->select('i.*')->get();
        $done = $failed = $awaiting = 0;
        foreach ($items as $item) {
            // One worker per item: a second click, or a second administrator, finds it taken.
            $mine = DB::table('narssa_manifest_item')->where('id', $item->id)
                ->where(fn ($w) => $w->whereIn('disposal_status', ['none', 'failed'])
                    ->orWhere(fn ($x) => $x->where('disposal_status', 'working')->where('updated_at', '<', date('Y-m-d H:i:s', time() - 1800))))
                ->update(['disposal_status' => 'working', 'disposal_error' => null, 'updated_at' => date('Y-m-d H:i:s')]);
            if (!$mine) {
                continue;
            }
            try {
                $this->disposeItem($m, $item, $opt, $userId);
                DB::table('narssa_manifest_item')->where('id', $item->id)->update(['disposal_status' => 'disposed', 'disposed_by' => $userId, 'disposed_at' => date('Y-m-d H:i:s')]);
                ++$done;
            } catch (HandoffRequested $e) {
                DB::table('narssa_manifest_item')->where('id', $item->id)->update(['disposal_status' => 'awaiting_owner', 'disposal_error' => mb_substr($e->getMessage(), 0, 1000)]);
                ++$awaiting;
            } catch (\Throwable $e) {
                DB::table('narssa_manifest_item')->where('id', $item->id)->update(['disposal_status' => 'failed', 'disposal_error' => mb_substr($e->getMessage(), 0, 1000)]);
                $this->audit('narssa_disposal_failed', $id, $userId, ['item' => $item->id, 'error' => $e->getMessage()]);
                ++$failed;
            }
        }
        $left = DB::table('narssa_manifest_item')->where('manifest_id', $id)->where('decision', 'approved')->whereNotIn('disposal_status', ['disposed', 'withheld'])->exists();
        if (!$left) {
            DB::table('narssa_manifest')->where('id', $id)->update(['status' => 'closed', 'closed_at' => date('Y-m-d H:i:s')]);
        }

        return ['disposed' => $done, 'failed' => $failed, 'awaiting' => $awaiting];
    }

    /** Keep an approved item (for example one refused for shared storage) so the manifest can close. The record stays as it is. */
    public function withhold(int $id, int $itemId, string $reason, int $userId): void
    {
        $reason = trim($reason);
        if ('' === $reason) {
            throw new \RuntimeException('Give the reason for withholding the item');
        }
        DB::connection()->transaction(function () use ($id, $itemId, $reason, $userId) {
            $this->withholdItem($id, $itemId, $reason, $userId, ['none', 'failed', 'awaiting_owner']);
            // An administrator who stops waiting for the owner closes the request too.
            if ($this->has('narssa_disposal_handoff')) {
                DB::table('narssa_disposal_handoff')->where('manifest_item_id', $itemId)->where('status', 'awaiting')
                    ->update(['status' => 'withdrawn', 'decided_by' => $userId, 'decided_at' => date('Y-m-d H:i:s'), 'reason' => mb_substr($reason, 0, 1000)]);
            }
        });
    }

    private function withholdItem(int $id, int $itemId, string $reason, int $userId, array $from): void
    {
        $this->inStatus($id, ['replied']);
        $n = DB::table('narssa_manifest_item')->where('manifest_id', $id)->where('id', $itemId)->where('decision', 'approved')
            ->whereIn('disposal_status', $from)->update(['disposal_status' => 'withheld', 'disposal_error' => mb_substr($reason, 0, 1000)]);
        if (!$n) {
            throw new \RuntimeException('Only an approved item that has not been disposed of can be withheld');
        }
        $this->audit('narssa_disposal_withheld', $id, $userId, ['item' => $itemId, 'reason' => $reason]);
        if (!DB::table('narssa_manifest_item')->where('manifest_id', $id)->where('decision', 'approved')->whereNotIn('disposal_status', ['disposed', 'withheld'])->exists()) {
            DB::table('narssa_manifest')->where('id', $id)->update(['status' => 'closed', 'closed_at' => date('Y-m-d H:i:s')]);
        }
    }

    // ---- shared-storage hand-off ------------------------------------

    /** Ask the named owner to confirm the files of an item on shared storage. Nothing is deleted. */
    private function requestHandoff(object $m, object $item, int $io, array $shared, int $userId): string
    {
        if (!$this->has('narssa_disposal_handoff')) {
            throw new \RuntimeException('The hand-off table is missing. Run the plugin schema installer. Nothing was deleted');
        }
        $owner = $this->sharedOwner();
        $name = $owner ? DB::table('user')->where('id', $owner)->value('username') : null;
        if (!$name) {
            throw new \RuntimeException('Refused: files on shared storage, and no shared-storage owner is chosen in Settings. Nothing was deleted');
        }
        DB::table('narssa_disposal_handoff')->updateOrInsert(['manifest_item_id' => $item->id], [
            'manifest_id' => $m->id, 'information_object_id' => $io, 'status' => 'awaiting', 'owner_id' => $owner,
            'requested_by' => $userId, 'requested_at' => date('Y-m-d H:i:s'),
            'confirmed_files' => null, 'decided_by' => null, 'decided_at' => null, 'reason' => null,
        ]);
        $this->audit('narssa_disposal_handoff_requested', (int) $m->id, $userId, ['information_object_id' => $io, 'item' => $item->id, 'owner' => $owner, 'files' => $shared]);

        return "Waiting for the shared-storage owner ({$name}) to confirm the files: ".self::nameFiles($shared).'. Nothing was deleted';
    }

    /** Requests waiting for the owner, newest manifest last. */
    public function handoffs(): array
    {
        if (!$this->has('narssa_disposal_handoff')) {
            return [];
        }

        return DB::table('narssa_disposal_handoff as h')->join('narssa_manifest_item as i', 'i.id', '=', 'h.manifest_item_id')
            ->join('narssa_manifest as m', 'm.id', '=', 'h.manifest_id')
            ->where('h.status', 'awaiting')->where('i.disposal_status', 'awaiting_owner')->where('m.status', 'replied')
            ->orderBy('h.id')->select('h.*', 'i.reference', 'i.title', 'm.manifest_number', 'm.authority_number', 'm.action_type')->get()->all();
    }

    /** Every file of the record as it is on disk now, with its checksum and whether it is on shared storage. */
    public function handoffFiles(int $io): array
    {
        $paths = $this->sharedPaths();

        return array_map(fn ($f) => $f + ['shared' => (bool) self::onShared([$f], $paths)], self::hashFiles($this->itemFiles($io)));
    }

    /** The record's files plus any listed on an unfinished stub, as disposal sees them. */
    private function itemFiles(int $io): array
    {
        $stub = DB::table('narssa_disposal_stub')->where('information_object_id', $io)->value('files');

        return array_merge($this->fileList($io), $stub ? (json_decode($stub, true) ?: []) : []);
    }

    private function waiting(int $handoffId, int $userId): object
    {
        if (!self::mayConfirm($userId, $this->sharedOwner())) {
            throw new \RuntimeException('Only the shared-storage owner named in the NARSSA settings may confirm or decline');
        }
        if ('handoff' !== $this->sharedMode()) {
            throw new \RuntimeException('Hand-off is switched off in the NARSSA settings');
        }
        $h = $this->has('narssa_disposal_handoff') ? DB::table('narssa_disposal_handoff')->where('id', $handoffId)->lockForUpdate()->first() : null;
        if (!$h || 'awaiting' !== $h->status) {
            throw new \RuntimeException('This request is no longer waiting for you');
        }

        return $h;
    }

    /**
     * The owner confirms the files may go. The checksums confirmed are kept, and
     * disposal checks them again before anything is deleted.
     */
    public function confirmHandoff(int $handoffId, string $digest, int $userId): void
    {
        $h = $this->waiting($handoffId, $userId);
        $files = $this->handoffFiles((int) $h->information_object_id);
        if (!hash_equals(self::digest($files), $digest)) {
            throw new \RuntimeException('The files have changed since this page was opened. Check the list again before confirming');
        }
        DB::connection()->transaction(function () use ($handoffId, $userId, $files) {
            $h = $this->waiting($handoffId, $userId);
            $this->inStatus((int) $h->manifest_id, ['replied']);
            $n = DB::table('narssa_manifest_item')->where('id', $h->manifest_item_id)->where('disposal_status', 'awaiting_owner')
                ->update(['disposal_status' => 'none', 'disposal_error' => null]);
            if (!$n) {
                throw new \RuntimeException('This request is no longer waiting for you');
            }
            DB::table('narssa_disposal_handoff')->where('id', $h->id)->update(['status' => 'confirmed', 'confirmed_files' => json_encode($files),
                'decided_by' => $userId, 'decided_at' => date('Y-m-d H:i:s')]);
            $this->audit('narssa_disposal_handoff_confirmed', (int) $h->manifest_id, $userId, ['information_object_id' => (int) $h->information_object_id,
                'item' => (int) $h->manifest_item_id, 'files' => array_column($files, 'sha256', 'real')]);
        });
    }

    /** The owner declines: the item is withheld with the owner's reason and the record is kept. */
    public function declineHandoff(int $handoffId, string $reason, int $userId): void
    {
        $reason = trim($reason);
        if ('' === $reason) {
            throw new \RuntimeException('Give the reason for declining');
        }
        DB::connection()->transaction(function () use ($handoffId, $reason, $userId) {
            $h = $this->waiting($handoffId, $userId);
            DB::table('narssa_disposal_handoff')->where('id', $h->id)->update(['status' => 'declined', 'reason' => mb_substr($reason, 0, 1000),
                'decided_by' => $userId, 'decided_at' => date('Y-m-d H:i:s')]);
            $this->audit('narssa_disposal_handoff_declined', (int) $h->manifest_id, $userId, ['information_object_id' => (int) $h->information_object_id,
                'item' => (int) $h->manifest_item_id, 'reason' => $reason]);
            $this->withholdItem((int) $h->manifest_id, (int) $h->manifest_item_id, 'Declined by the shared-storage owner: '.$reason, $userId, ['awaiting_owner']);
        });
    }

    private function disposeItem(object $m, object $item, array $opt, int $userId): void
    {
        $io = (int) $item->information_object_id;
        $this->freshRead();
        $row = DB::table('information_object')->where('id', $io)->first();
        if (!$row || $io <= 1) {
            throw new \RuntimeException('The record no longer exists');
        }
        if ($this->held($row)) {
            throw new \RuntimeException('The record is under a legal hold');
        }
        $open = DB::table('information_object as c')->where('c.lft', '>', $row->lft)->where('c.rgt', '<', $row->rgt)
            ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('narssa_disposal_stub as ns')->whereColumn('ns.information_object_id', 'c.id')->where('ns.status', 'complete'))->count();
        if ($open) {
            throw new \RuntimeException("{$open} lower-level record(s) have not been disposed of");
        }
        $stub = DB::table('narssa_disposal_stub')->where('information_object_id', $io)->first();
        if ($stub && (int) $stub->manifest_item_id !== (int) $item->id) {
            throw new \RuntimeException('The record was already disposed of on another manifest');
        }
        // Shared storage: refuse, or ask the owner, before anything is touched.
        $files = array_merge($this->fileList($io), $stub ? (json_decode($stub->files, true) ?: []) : []);
        if ($shared = self::onShared($files, $this->sharedPaths())) {
            $h = 'handoff' === $this->sharedMode() && $this->has('narssa_disposal_handoff')
                ? DB::table('narssa_disposal_handoff')->where('manifest_item_id', $item->id)->first() : null;
            if ('handoff' === $this->sharedMode() && !($h && 'confirmed' === $h->status)) {
                throw new HandoffRequested($this->requestHandoff($m, $item, $io, $shared, $userId));
            }
            if ('handoff' !== $this->sharedMode()) {
                $this->audit('narssa_disposal_refused_shared_storage', (int) $m->id, $userId, ['information_object_id' => $io, 'files' => $shared]);

                throw new \RuntimeException('Refused: files on shared storage, which another system may use: '.self::nameFiles($shared)
                    .'. Download the deletion list for the owner of that storage, or withhold the item');
            }
            // Confirmed by the owner: read every file again now, the last step before deleting.
            // An unfinished stub means an earlier run passed this check and began deleting, so files already gone are expected.
            if ($why = self::filesChanged(json_decode((string) $h->confirmed_files, true) ?: [], self::hashFiles($files), (bool) $stub)) {
                DB::table('narssa_disposal_handoff')->where('id', $h->id)->update(['status' => 'changed', 'reason' => mb_substr($why, 0, 1000)]);
                $this->audit('narssa_disposal_refused_files_changed', (int) $m->id, $userId, ['information_object_id' => $io, 'item' => $item->id, 'detail' => $why]);

                throw new \RuntimeException('Refused: files changed after confirmation ('.mb_substr($why, 0, 300).'). Nothing was deleted in this run. Run disposal again to ask the shared-storage owner afresh, or withhold the item');
            }
        }
        if (!$stub) {
            $now = date('Y-m-d H:i:s');
            $data = [
                'information_object_id' => $io, 'manifest_id' => $m->id, 'manifest_item_id' => $item->id,
                'reference' => $item->reference, 'title' => $item->title, 'dates' => $item->dates,
                'authority_number' => $m->authority_number, 'authority_date' => $m->authority_date,
                'method' => $opt['method'], 'witness' => mb_substr(trim($opt['witness'] ?? ''), 0, 255) ?: null,
                'visibility' => 'public' === ($opt['visibility'] ?? '') ? 'public' : 'staff', 'show_title' => empty($opt['show_title']) ? 0 : 1,
                'files' => json_encode($this->fileList($io)), 'disposed_by' => $userId, 'disposed_at' => $now,
            ];
            $data['record_hash'] = hash('sha256', json_encode($data));
            DB::table('narssa_disposal_stub')->insert($data);
            $stub = DB::table('narssa_disposal_stub')->where('information_object_id', $io)->first();
            $this->audit('narssa_disposal_started', (int) $m->id, $userId, ['information_object_id' => $io, 'authority' => $m->authority_number]);
        }
        $this->removeFiles($io, json_decode($stub->files, true) ?: []);
        $this->strip($io, $stub, $m);
        // Index before marking complete: an index failure leaves the item to run again.
        $this->freshRead();
        \QubitInformationObject::clearCache();
        \QubitSearch::getInstance()->update(\QubitInformationObject::getById($io));
        DB::table('narssa_disposal_stub')->where('id', $stub->id)->update(['status' => 'complete']);
        $this->audit('narssa_disposed', (int) $m->id, $userId, ['information_object_id' => $io, 'stub' => $stub->id, 'hash' => $stub->record_hash]);
    }

    /**
     * AtoM holds one Propel transaction open for the whole web request, and this
     * class writes on a second connection. Without a commit here, Propel reads
     * (the search index among them) still see the record as it was before.
     */
    private function freshRead(): void
    {
        $c = \Propel::getConnection();
        if ($c->isInTransaction()) {
            $c->commit();
            $c->beginTransaction();
        }
    }

    private function fileList(int $io): array
    {
        $out = [];
        $dos = $this->digitalObjects($io);
        foreach ($dos as $d) {
            if ($d->path && $d->name && 0 === strpos($d->path, '/uploads/')) {
                $out[] = ['file' => \sfConfig::get('sf_web_dir').$d->path.$d->name, 'path' => $d->path, 'name' => $d->name, 'checksum' => $d->checksum, 'bytes' => (int) $d->byte_size];
            }
        }
        $ids = array_map(fn ($d) => $d->id, $dos);
        foreach (self::FILE_COLUMNS as $t => $cols) {
            if (!$ids || !$this->has($t)) {
                continue;
            }
            foreach (DB::table($t)->whereIn('digital_object_id', $ids)->get($cols) as $r) {
                foreach ($cols as $c) {
                    if ($f = $this->ownFile((string) $r->$c)) {
                        $out[] = ['file' => $f, 'bytes' => (int) @filesize($f)];
                    }
                }
            }
        }

        return $out;
    }

    /** A stored path, only if it resolves to a file in AtoM's uploads or an AHG private store. */
    private function ownFile(string $p): ?string
    {
        if ('' === $p) {
            return null;
        }
        foreach ([$p, \sfConfig::get('sf_web_dir').'/'.ltrim($p, '/')] as $c) {
            $real = is_file($c) ? realpath($c) : false;
            foreach ([realpath(\sfConfig::get('sf_upload_dir')), realpath(\sfConfig::get('sf_upload_dir').'/r'), '/var/lib/ahg-'] as $base) {
                if ($real && $base && 0 === strpos($real, $base)) {
                    return $c;
                }
            }
        }

        return null;
    }

    private function removeFiles(int $io, array $files): void
    {
        foreach (DB::table('digital_object')->where('object_id', $io)->pluck('id') as $doId) {
            $dos = $this->digitalObjects($io);
            foreach (self::CONTENT_DO as $t) {
                if ($this->has($t)) {
                    DB::table($t)->whereIn('digital_object_id', array_map(fn ($d) => $d->id, $dos))->delete();
                }
            }
            if ($do = \QubitDigitalObject::getById($doId)) {
                $do->delete();
            }
        }
        $this->freshRead();
        foreach ($files as $f) {
            if (isset($f['path']) && DB::table('digital_object')->where('path', $f['path'])->where('name', $f['name'])->exists()) {
                continue; // another record uses the same file
            }
            clearstatcache(true, $f['file']);
            if (is_file($f['file']) && !@unlink($f['file'])) {
                throw new \RuntimeException('A file could not be removed: '.basename($f['file']));
            }
        }
    }

    private function strip(int $io, object $stub, object $m): void
    {
        $public = 'public' === $stub->visibility;
        $title = ($public && !$stub->show_title) ? 'Disposed record' : ($stub->title ?: 'Disposed record');
        $what = 'transfer' === $m->action_type ? 'transferred to the National Archives' : 'disposed of';
        $note = sprintf('This record was %s on %s under disposal authority %s%s. Disposal manifest: %s. Method: %s.%s Only this stub is kept.',
            $what, substr($stub->disposed_at, 0, 10), $stub->authority_number, $stub->authority_date ? ' dated '.$stub->authority_date : '',
            $m->manifest_number, str_replace('_', ' ', $stub->method), $stub->dates ? ' Dates of the record: '.$stub->dates.'.' : '');

        DB::connection()->transaction(function () use ($io, $title, $note, $public) {
            foreach (self::CONTENT_IO as $t => $col) {
                if ($this->has($t)) {
                    DB::table($t)->where($col, $io)->delete();
                }
            }
            // Children in the object table (notes, events, properties, relations) go by their object row.
            $ids = [];
            foreach (['note' => 'object_id', 'event' => 'object_id', 'object_term_relation' => 'object_id', 'other_name' => 'object_id'] as $t => $col) {
                $rows = DB::table($t)->where($col, $io)->pluck('id')->all();
                if (in_array($t, ['event', 'object_term_relation'], true)) {
                    $ids = array_merge($ids, $rows);
                } else {
                    DB::table($t.'_i18n')->whereIn('id', $rows)->delete();
                    DB::table($t)->whereIn('id', $rows)->delete();
                }
            }
            $props = DB::table('property')->where('object_id', $io)->pluck('id')->all();
            DB::table('property_i18n')->whereIn('id', $props)->delete();
            DB::table('property')->whereIn('id', $props)->delete();
            $ids = array_merge($ids, DB::table('relation')->where('subject_id', $io)->orWhere('object_id', $io)->pluck('id')->all());
            DB::table('object')->whereIn('id', $ids)->whereIn('class_name', ['QubitEvent', 'QubitObjectTermRelation', 'QubitRelation'])->delete();

            $source = DB::table('information_object')->where('id', $io)->value('source_culture');
            DB::table('information_object_i18n')->where('id', $io)->where('culture', '!=', $source)->delete();
            $blank = [];
            foreach (DB::connection()->getSchemaBuilder()->getColumnListing('information_object_i18n') as $c) {
                if (!in_array($c, ['id', 'culture'], true)) {
                    $blank[$c] = null;
                }
            }
            DB::table('information_object_i18n')->updateOrInsert(['id' => $io, 'culture' => $source],
                array_merge($blank, ['title' => $title, 'scope_and_content' => $note]));
            $st = DB::table('status')->where('object_id', $io)->where('type_id', 158);
            $value = $public ? 160 : 159;
            if ($st->exists()) {
                $st->update(['status_id' => $value]);
            } else {
                DB::table('status')->insert(['object_id' => $io, 'type_id' => 158, 'status_id' => $value]);
            }
            // The slug usually repeats the title.
            if ($public && 'Disposed record' === $title) {
                DB::table('slug')->where('object_id', $io)->update(['slug' => 'disposed-record-'.$io]);
            }
            DB::table('object')->where('id', $io)->update(['updated_at' => date('Y-m-d H:i:s')]);
        });
    }

    public function stubs(int $limit = 500): array
    {
        return DB::table('narssa_disposal_stub as s')->join('narssa_manifest as m', 'm.id', '=', 's.manifest_id')
            ->leftJoin('slug', 'slug.object_id', '=', 's.information_object_id')
            ->orderByDesc('s.id')->limit($limit)->select('s.*', 'm.manifest_number', 'slug.slug')->get()->all();
    }

    // ---- private files, audit --------------------------------------

    public static function privateDir(): string
    {
        $dir = '/var/lib/ahg-narssa/'.basename(rtrim((string) \sfConfig::get('sf_root_dir'), '/'));
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir}. Create it, owned by www-data");
        }

        return $dir;
    }

    private function has(string $table): bool
    {
        return $this->tables[$table] ??= DB::connection()->getSchemaBuilder()->hasTable($table);
    }

    private function audit(string $action, int $id, int $userId, array $data = []): void
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0F | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3F | 0x80);
        try {
            DB::table('ahg_audit_log')->insert(['uuid' => vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)), 'action' => $action,
                'entity_type' => 'narssa_manifest', 'entity_id' => $id, 'user_id' => $userId, 'new_values' => json_encode($data), 'created_at' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            error_log('narssa audit: '.$e->getMessage());
        }
    }
}

/** Disposal of an item waits for the shared-storage owner; it is not a failure. */
class HandoffRequested extends \RuntimeException
{
}
