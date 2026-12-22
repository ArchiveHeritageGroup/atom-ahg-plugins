<?php

namespace AhgPortableExportPlugin\Services\Release;

use AhgPortableExportPlugin\Services\Release\Deposit\DepositDriver;
use AhgPortableExportPlugin\Services\Release\Deposit\InstitutionDepositDriver;
use AhgPortableExportPlugin\Services\Release\Deposit\ZenodoDepositDriver;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * PortableReleaseService - numbered, frozen, citable versions of a Portable
 * Export (catalogue#322, port of Heratio #1586).
 *
 *   freeze    copy the package, hash every file, write manifest + changelog
 *   approve   an administrator picks the deposit target; nothing leaves before this
 *   publish   DOIs as drafts, then the deposit, then the DOIs made findable
 *
 * Findable DOIs and published external deposits are permanent, so they come
 * last, after the steps that can still fail harmlessly. Each step is idempotent
 * and a failed publish stays 'approved' with its error, ready to retry.
 */
class PortableReleaseService
{
    public const FROZEN = 'frozen';
    public const APPROVED = 'approved';
    public const RELEASED = 'released';
    public const ABANDONED = 'abandoned';

    public const STATUS_LABELS = [
        'frozen' => 'Frozen - awaiting approval', 'approved' => 'Approved - publishing',
        'released' => 'Released', 'abandoned' => 'Abandoned - never published',
    ];
    public const FREEZE_LABELS = ['queued' => 'Waiting to freeze', 'running' => 'Freezing', 'done' => 'Frozen', 'failed' => 'Failed'];
    public const DEPOSIT_LABELS = ['approved' => 'Approved', 'deposited' => 'Deposited', 'failed' => 'Failed'];
    public const CORRECTION_TYPES = [
        'corrected_figure' => 'Corrected figure', 'corrected_metadata' => 'Corrected description',
        'withdrawn_record' => 'Withdrawn record', 'other' => 'Other',
    ];
    public const TARGET_TYPES = ['institution' => 'This institution\'s repository', 'zenodo' => 'Zenodo'];

    /** Longer than any freeze, so a live run is never declared dead. */
    public const FREEZE_STALE_SECONDS = 7200;

    private const JSON = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** @var \ahgDoiPlugin\Services\ReleaseDoiService|null */
    private $doi;
    private $inspector;
    private $gate;

    public function __construct($doi = null, ?PackageInspector $inspector = null, ?ReleaseGate $gate = null)
    {
        $this->doi = $doi;
        $this->inspector = $inspector ?: new PackageInspector();
        $this->gate = $gate ?: new ReleaseGate();
    }

    /** Loads the classes it needs; the plugins are not autoloaded on every runner. */
    public static function boot(): self
    {
        $base = dirname(__DIR__);
        foreach (['DisclosureGate.php', 'Release/ReleaseException.php', 'Release/PackageInspector.php', 'Release/ReleaseGate.php',
            'Release/Deposit/DepositDriver.php', 'Release/Deposit/InstitutionDepositDriver.php', 'Release/Deposit/ZenodoDepositDriver.php'] as $f) {
            require_once $base.'/'.$f;
        }
        $doi = null;
        $doiDir = dirname(__DIR__, 4).'/ahgDoiPlugin/lib/Services';
        if (is_file($doiDir.'/ReleaseDoiService.php')) {
            require_once $doiDir.'/DoiService.php';
            require_once $doiDir.'/ReleaseDoiService.php';
            $doi = new \ahgDoiPlugin\Services\ReleaseDoiService();
        }

        return new self($doi);
    }

    public function createSeries(int $exportId, array $data, int $userId): int
    {
        $export = DB::table('portable_export')->where('id', $exportId)->first();
        if (!$export) {
            throw new ReleaseException('Export not found.', ['The chosen export does not exist.']);
        }

        return (int) DB::table('portable_release_series')->insertGetId([
            'series_key' => bin2hex(random_bytes(6)),
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'creator_name' => $data['creator_name'],
            'publisher' => $data['publisher'],
            'license' => $data['license'] ?? null,
            'repository_id' => $this->owningRepository($export),
            'scope_hash' => $this->scopeHash($export),
            'scope_type' => $export->scope_type,
            'scope_slug' => $export->scope_slug,
            'scope_repository_id' => $export->scope_repository_id,
            'created_by' => $userId,
            'created_at' => self::now(),
            'updated_at' => self::now(),
        ]);
    }

    public function addCorrection(int $seriesId, array $data, int $userId): int
    {
        return (int) DB::table('portable_release_correction')->insertGetId([
            'series_id' => $seriesId,
            'correction_type' => $data['correction_type'],
            'record_ref' => $data['record_ref'] ?? null,
            'field_name' => $data['field_name'] ?? null,
            'old_value' => $data['old_value'] ?? null,
            'new_value' => $data['new_value'] ?? null,
            'reason' => $data['reason'],
            'created_by' => $userId,
            'created_at' => self::now(),
        ]);
    }

    /** Record a freeze for the background run. One at a time per series. */
    public function requestFreeze(int $seriesId, int $exportId, int $userId, ?string $notes = null): int
    {
        return DB::connection()->transaction(function () use ($seriesId, $exportId, $userId, $notes) {
            if (!DB::table('portable_release_series')->where('id', $seriesId)->lockForUpdate()->exists()) {
                throw new ReleaseException('Freeze refused.', ['The series does not exist.']);
            }
            $cutoff = date('Y-m-d H:i:s', time() - self::FREEZE_STALE_SECONDS);
            $stale = DB::table('portable_release_freeze_request')->where('series_id', $seriesId)
                ->whereIn('status', ['queued', 'running'])
                ->whereRaw('COALESCE(started_at, created_at) < ?', [$cutoff])->pluck('id');
            foreach ($stale as $id) {
                $this->failFreezeRequest((int) $id, 'The freeze stopped without finishing. Try again.');
            }
            if (DB::table('portable_release_freeze_request')->where('series_id', $seriesId)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new ReleaseException('Freeze refused.', ['Another version of this series is being frozen.']);
            }

            return (int) DB::table('portable_release_freeze_request')->insertGetId([
                'series_id' => $seriesId,
                'export_id' => $exportId,
                'release_notes' => $notes,
                'status' => 'queued',
                'requested_by' => $userId,
                'created_at' => self::now(),
            ]);
        });
    }

    /** The background half of a freeze. Records its own outcome on the request row. */
    public function runFreezeRequest(int $requestId): void
    {
        $claimed = DB::table('portable_release_freeze_request')->where('id', $requestId)->where('status', 'queued')
            ->update(['status' => 'running', 'started_at' => self::now()]);
        if (1 !== $claimed) {
            return;
        }
        $request = DB::table('portable_release_freeze_request')->where('id', $requestId)->first();
        try {
            $releaseId = $this->freeze((int) $request->series_id, (int) $request->export_id, (int) $request->requested_by, $request->release_notes);
            DB::table('portable_release_freeze_request')->where('id', $requestId)
                ->update(['status' => 'done', 'release_id' => $releaseId, 'finished_at' => self::now()]);
        } catch (ReleaseException $e) {
            $this->recordFreezeFailure($requestId, $e->failures ?: [$e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('portable release freeze '.$requestId.': '.$e->getMessage());
            $this->recordFreezeFailure($requestId, ['The freeze failed unexpectedly. See the PHP error log.']);
        }
    }

    public function failFreezeRequest(int $requestId, string $message): void
    {
        $request = DB::table('portable_release_freeze_request')->where('id', $requestId)->first();
        if (!$request || !in_array($request->status, ['queued', 'running'], true)) {
            return;
        }
        $this->recordFreezeFailure($requestId, [$message]);
    }

    private function recordFreezeFailure(int $requestId, array $failures): void
    {
        DB::table('portable_release_freeze_request')->where('id', $requestId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed',
            'failures' => json_encode(array_slice(array_values($failures), 0, 50), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'finished_at' => self::now(),
        ]);
    }

    /**
     * Give up on a version that has not gone public, so the series can move on.
     * The row and its number stay: numbers are never reused. Its corrections go
     * back to the pending log for the next version.
     */
    public function abandon(int $releaseId, string $reason, int $userId): void
    {
        $lock = 'portable-release-publish:'.$releaseId;
        if (!self::lock($lock)) {
            throw new ReleaseException('Abandon refused.', ['This version is being published right now.']);
        }
        try {
            $release = $this->release($releaseId);
            if (!in_array($release->status, [self::FROZEN, self::APPROVED], true)) {
                throw new ReleaseException('Abandon refused.', ['Only a frozen or approved version that has not been released can be abandoned.']);
            }
            if (self::APPROVED === $release->status) {
                $this->assertNothingPublic($release);
            }
            DB::connection()->transaction(function () use ($release, $reason, $userId) {
                $claimed = DB::table('portable_release')->where('id', $release->id)->where('status', $release->status)
                    ->update(['status' => self::ABANDONED, 'last_error' => null, 'updated_at' => self::now()]);
                if (1 !== $claimed) {
                    throw new ReleaseException('Abandon refused.', ['This version changed just now. Reload the page.']);
                }
                DB::table('portable_release_abandonment')->insert([
                    'release_id' => $release->id,
                    'previous_status' => $release->status,
                    'reason' => $reason,
                    'abandoned_by' => $userId,
                    'abandoned_at' => self::now(),
                ]);
                DB::table('portable_release_correction')->where('release_id', $release->id)->update(['release_id' => null]);
            });
        } finally {
            self::unlock($lock);
        }
    }

    /** A findable DOI or a published deposit is permanent; an unpublished draft deposit is removed. */
    private function assertNothingPublic(object $release): void
    {
        if ('findable' === $release->doi_state) {
            throw new ReleaseException('Abandon refused.', ['The version DOI is already findable and cannot be withdrawn.']);
        }
        $series = DB::table('portable_release_series')->where('id', $release->series_id)->first();
        if ('draft' === $release->doi_state) {
            $remote = $this->doi()->remoteState(null !== $series->repository_id ? (int) $series->repository_id : null, $release->version_doi);
            if (!$remote['ok']) {
                throw new ReleaseException('Abandon refused.', ['DataCite could not confirm the version DOI is still a draft. Try again later.']);
            }
            if (!in_array($remote['state'], [null, 'draft'], true)) {
                throw new ReleaseException('Abandon refused.', ['The version DOI is already public at DataCite and cannot be withdrawn.']);
            }
        }
        $deposit = DB::table('portable_release_deposit')->where('release_id', $release->id)->first();
        if (!$deposit) {
            return;
        }
        $target = DB::table('portable_release_target')->where('id', $deposit->target_id)->first();
        if (!$target) {
            if (!empty($deposit->external_id)) {
                throw new ReleaseException('Abandon refused.', ['The deposit target no longer exists, so the deposit cannot be confirmed as unpublished.']);
            }

            return;
        }
        if ('deposited' === $deposit->status && 'institution' !== $target->target_type) {
            throw new ReleaseException('Abandon refused.', ['This version has already been deposited externally.']);
        }
        $this->driver($target)->discard($target, $deposit);
    }

    /** Create the next numbered version from a completed export and freeze it. */
    public function freeze(int $seriesId, int $exportId, int $userId, ?string $notes = null): int
    {
        $lock = 'portable-release-freeze:'.$seriesId;
        if (!self::lock($lock)) {
            throw new ReleaseException('Freeze refused.', ['Another version of this series is being frozen.']);
        }
        try {
            return $this->freezeLocked($seriesId, $exportId, $userId, $notes);
        } finally {
            self::unlock($lock);
        }
    }

    private function freezeLocked(int $seriesId, int $exportId, int $userId, ?string $notes): int
    {
        $series = DB::table('portable_release_series')->where('id', $seriesId)->first();
        $export = DB::table('portable_export')->where('id', $exportId)->first();
        if (!$series || !$export) {
            throw new ReleaseException('Freeze refused.', ['The series or export does not exist.']);
        }
        $root = self::storageRoot().'/'.$series->series_key;
        // This series' lock is held, so any temporary folder is from a killed run.
        foreach (glob($root.'/.tmp-*', GLOB_ONLYDIR) ?: [] as $stale) {
            $this->removeDir($stale);
        }
        if (!hash_equals($series->scope_hash, $this->scopeHash($export))) {
            throw new ReleaseException('Freeze refused.', ['This export covers a different scope from the series.']);
        }
        if (empty($export->output_path) || !file_exists($export->output_path)) {
            throw new ReleaseException('Freeze refused.', ['The export file is no longer on disk. Build a new export.']);
        }
        if (DB::table('portable_release')->where('series_id', $seriesId)->where('export_id', $exportId)->exists()) {
            throw new ReleaseException('Freeze refused.', ['This export has already been used for a version of this series. Build a new export.']);
        }

        $latest = DB::table('portable_release')->where('series_id', $seriesId)
            ->where('status', '!=', self::ABANDONED)->orderByDesc('version_number')->first();
        if ($latest && self::RELEASED !== $latest->status && !$this->isStranded($latest)) {
            throw new ReleaseException('Freeze refused.', ['Version '.$latest->version_number.' must be released or abandoned first.']);
        }
        // A stranded version never became a release, so changes are listed from the last real one.
        $previous = $latest && self::RELEASED !== $latest->status
            ? $this->releasedBefore($seriesId, (int) $latest->version_number) : $latest;

        $config = $this->doi()->getConfig(null !== $series->repository_id ? (int) $series->repository_id : null);
        if ($problem = $this->doi()->unconfigured($config)) {
            throw new ReleaseException('Freeze refused.', [$problem]);
        }

        // Counted over every row: an abandoned version keeps its number.
        $version = (int) DB::table('portable_release')->where('series_id', $seriesId)->max('version_number') + 1;
        $conceptDoi = $series->concept_doi ?: $this->doi()->conceptDoi($config, $series->series_key);
        $versionDoi = $this->doi()->versionDoi($conceptDoi, $version);

        if (!is_dir($root) && !@mkdir($root, 0775, true) && !is_dir($root)) {
            throw new ReleaseException('Freeze failed.', ['The release storage folder could not be created: '.self::storageRoot()]);
        }
        $tmp = $root.'/.tmp-'.bin2hex(random_bytes(6));
        $final = $root.'/v'.$version.'-'.bin2hex(random_bytes(4));
        mkdir($tmp, 0775);

        try {
            $package = $tmp.'/package.zip';
            $this->copyPackage((string) $export->output_path, $package);
            $inspection = $this->inspector->inspect($package);

            $failures = $this->gate->checkPackage($export, $inspection);
            if ([] !== $failures) {
                throw new ReleaseException('This package did not pass the disclosure checks.', $failures);
            }
            if ($latest && 'custom' === $series->scope_type) {
                $this->assertSameSelection($latest, $inspection['records']);
            }

            $corrections = DB::table('portable_release_correction')
                ->where('series_id', $seriesId)->whereNull('release_id')->orderBy('id')->get()->all();
            $previousIndex = $previous ? $this->readIndex($previous) : null;
            $changes = $this->diff($previousIndex['records'] ?? null, $inspection['records'], $corrections);
            $changelog = $this->renderChangelog($series, $version, $previous, $changes, $notes);
            file_put_contents($tmp.'/CHANGELOG.md', $changelog);

            $disclosure = json_decode((string) ($export->disclosure_summary ?? ''), true);
            $packageSha = hash_file('sha256', $package);
            $frozenAt = self::now();
            $manifest = [
                'schema' => 'ahg-portable-release/1',
                'series' => ['key' => $series->series_key, 'title' => $series->title, 'concept_doi' => $conceptDoi],
                'version' => $version,
                'version_doi' => $versionDoi,
                'previous_version_doi' => $previous->version_doi ?? null,
                'frozen_at' => date('c', strtotime($frozenAt)),
                'package' => ['file' => 'package.zip', 'sha256' => $packageSha, 'bytes' => filesize($package)],
                'changelog_sha256' => hash('sha256', $changelog),
                'record_count' => count($inspection['records']),
                'disclosure' => [
                    'records_included' => $disclosure['records_included'] ?? null,
                    'withheld' => $disclosure['withheld'] ?? [],
                ],
                'files' => $inspection['files'],
            ];
            $manifestJson = json_encode($manifest, self::JSON);
            file_put_contents($tmp.'/release-manifest.json', $manifestJson);

            // Private to this system: used for the next diff and to re-check access. Never deposited.
            file_put_contents($tmp.'/record-index.json', json_encode([
                'records' => $inspection['records'],
                'asset_record_ids' => $inspection['asset_record_ids'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            // What every public request re-checks, kept apart so it never loads the fingerprints.
            file_put_contents($tmp.'/record-ids.json', json_encode([
                'record_ids' => array_keys($inspection['records']),
                'asset_record_ids' => $inspection['asset_record_ids'],
            ]));
            file_put_contents($tmp.'/SHA256SUMS',
                $packageSha."  package.zip\n"
                .hash('sha256', $manifestJson)."  release-manifest.json\n"
                .hash('sha256', $changelog)."  CHANGELOG.md\n");

            foreach (['package.zip', 'CHANGELOG.md', 'release-manifest.json', 'record-index.json', 'record-ids.json', 'SHA256SUMS'] as $f) {
                chmod($tmp.'/'.$f, 0444);
            }
            if (!rename($tmp, $final)) {
                throw new ReleaseException('Freeze failed.', ['The frozen version could not be moved into place.']);
            }
            $tmp = $final;
            chmod($final, 0555);

            return DB::connection()->transaction(function () use ($series, $seriesId, $exportId, $version, $conceptDoi, $versionDoi, $final, $packageSha, $manifestJson, $changelog, $inspection, $changes, $notes, $userId, $frozenAt, $corrections) {
                if (empty($series->concept_doi)) {
                    DB::table('portable_release_series')->where('id', $seriesId)->update(['concept_doi' => $conceptDoi, 'updated_at' => self::now()]);
                }
                $id = (int) DB::table('portable_release')->insertGetId([
                    'series_id' => $seriesId,
                    'version_number' => $version,
                    'export_id' => $exportId,
                    'status' => self::FROZEN,
                    'frozen_path' => $final,
                    'package_sha256' => $packageSha,
                    'package_bytes' => filesize($final.'/package.zip'),
                    'manifest_sha256' => hash('sha256', $manifestJson),
                    'changelog_sha256' => hash('sha256', $changelog),
                    'file_count' => count($inspection['files']),
                    'record_count' => count($inspection['records']),
                    'version_doi' => $versionDoi,
                    'changelog_json' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'release_notes' => $notes,
                    'frozen_by' => $userId,
                    'frozen_at' => $frozenAt,
                    'created_at' => self::now(),
                    'updated_at' => self::now(),
                ]);
                $ids = array_map(function ($c) { return $c->id; }, $corrections);
                if ($ids) {
                    DB::table('portable_release_correction')->whereIn('id', $ids)->update(['release_id' => $id]);
                }

                return $id;
            });
        } catch (\Throwable $e) {
            $this->removeDir($tmp);

            throw $e;
        }
    }

    /** The administrator's approval. Nothing is sent anywhere until this has happened. */
    public function approve(int $releaseId, int $targetId, int $userId): void
    {
        $release = $this->release($releaseId);
        $series = DB::table('portable_release_series')->where('id', $release->series_id)->first();
        if (self::FROZEN !== $release->status) {
            throw new ReleaseException('Approval refused.', ['Only a frozen version awaiting approval can be approved.']);
        }
        $target = DB::table('portable_release_target')->where('id', $targetId)->where('is_active', 1)->first();
        if (!$target || (null !== $target->repository_id && (int) $target->repository_id !== (int) $series->repository_id)) {
            throw new ReleaseException('Approval refused.', ['That deposit target is not available to this series.']);
        }
        if ('institution' !== $target->target_type && empty($series->license)) {
            throw new ReleaseException('Approval refused.', ['An external deposit needs a licence on the series.']);
        }
        $this->publicUrl($series); // refuses an address a DOI could never resolve to

        $failures = array_merge($this->verifyFrozen($release), $this->disclosureFailures($release));
        if ([] !== $failures) {
            throw new ReleaseException('This version can no longer be approved.', $failures);
        }

        DB::connection()->transaction(function () use ($release, $targetId, $userId) {
            $claimed = DB::table('portable_release')->where('id', $release->id)->where('status', self::FROZEN)
                ->update(['status' => self::APPROVED, 'approved_by' => $userId, 'approved_at' => self::now(), 'last_error' => null, 'updated_at' => self::now()]);
            if (1 !== $claimed) {
                throw new ReleaseException('Approval refused.', ['This version was approved by someone else just now.']);
            }
            DB::table('portable_release_deposit')->insert([
                'release_id' => $release->id,
                'target_id' => $targetId,
                'status' => 'approved',
                'approved_by' => $userId,
                'approved_at' => self::now(),
                'created_at' => self::now(),
                'updated_at' => self::now(),
            ]);
        });
    }

    /** @return array{ok:bool, error:?string} */
    public function publish(int $releaseId): array
    {
        $lock = 'portable-release-publish:'.$releaseId;
        if (!self::lock($lock)) {
            return ['ok' => false, 'error' => 'This version is already being published.'];
        }
        try {
            if (self::ABANDONED === DB::table('portable_release')->where('id', $releaseId)->value('status')) {
                return ['ok' => false, 'error' => 'This version was abandoned.'];
            }
            $this->publishLocked($releaseId);
            DB::table('portable_release')->where('id', $releaseId)->update(['last_error' => null]);

            return ['ok' => true, 'error' => null];
        } catch (\Throwable $e) {
            $message = $e instanceof ReleaseException && $e->failures ? implode(' ', $e->failures) : $e->getMessage();
            $message = mb_substr($message, 0, 2000);
            DB::table('portable_release')->where('id', $releaseId)->update(['last_error' => $message, 'updated_at' => self::now()]);

            return ['ok' => false, 'error' => $message];
        } finally {
            self::unlock($lock);
        }
    }

    private function publishLocked(int $releaseId): void
    {
        $release = $this->release($releaseId);
        if (self::RELEASED === $release->status) {
            return;
        }
        $deposit = DB::table('portable_release_deposit')->where('release_id', $releaseId)->first();
        if (self::APPROVED !== $release->status || !$deposit || empty($deposit->approved_by)) {
            throw new ReleaseException('Publish refused.', ['This version has not been approved by an administrator.']);
        }
        if (DB::table('portable_release')->where('series_id', $release->series_id)->where('status', '!=', self::ABANDONED)
            ->where('version_number', '>', $release->version_number)->exists()) {
            throw new ReleaseException('Publish refused.', ['A later version has replaced this one, so it can no longer be published.']);
        }
        $failures = array_merge($this->verifyFrozen($release), $this->disclosureFailures($release));
        if ([] !== $failures) {
            if ('findable' === $release->doi_state) {
                $failures[] = 'The version DOI is already public, so this version cannot be abandoned. Its public page stays up with the package withheld. To move on, freeze a new version from an export without these records.';
            }

            throw new ReleaseException('Publish refused.', $failures);
        }

        $series = DB::table('portable_release_series')->where('id', $release->series_id)->first();
        $repo = null !== $series->repository_id ? (int) $series->repository_id : null;
        $landing = $this->publicUrl($series, (int) $release->version_number);
        $previous = $this->releasedBefore((int) $series->id, (int) $release->version_number);

        // 1. Drafts: proves credentials and metadata while everything is still reversible.
        if ('none' === $series->concept_doi_state) {
            $this->syncDoi($repo, $series->concept_doi, $this->conceptAttributes($series, $release), false);
            DB::table('portable_release_series')->where('id', $series->id)->update(['concept_doi_state' => 'draft', 'updated_at' => self::now()]);
        }
        if ('none' === $release->doi_state) {
            $this->syncDoi($repo, $release->version_doi, $this->versionAttributes($series, $release, $previous), false);
            DB::table('portable_release')->where('id', $releaseId)->update(['doi_state' => 'draft', 'updated_at' => self::now()]);
        }

        // 2. The approved deposit.
        if ('deposited' !== $deposit->status) {
            $target = DB::table('portable_release_target')->where('id', $deposit->target_id)->first();
            if (!$target || !(int) $target->is_active) {
                throw new ReleaseException('Deposit refused.', ['The approved deposit target is no longer active.']);
            }
            try {
                $result = $this->driver($target)->deposit($target, $deposit, [
                    'package' => $release->frozen_path.'/package.zip',
                    'manifest' => $release->frozen_path.'/release-manifest.json',
                    'changelog' => $release->frozen_path.'/CHANGELOG.md',
                    'base_name' => 'portable-'.$series->series_key.'-v'.$release->version_number,
                ], [
                    'title' => $series->title,
                    'creator' => $series->creator_name,
                    'description' => $series->description ?: $series->title,
                    'version' => 'v'.$release->version_number,
                    'doi' => $release->version_doi,
                    'concept_doi' => $series->concept_doi,
                    'previous_doi' => $previous->version_doi ?? null,
                    'license' => $series->license,
                    'date' => date('Y-m-d'),
                    'landing_url' => $landing,
                ], function (string $externalId) use ($deposit) {
                    DB::table('portable_release_deposit')->where('id', $deposit->id)->update(['external_id' => $externalId, 'updated_at' => self::now()]);
                });
            } catch (\Throwable $e) {
                DB::table('portable_release_deposit')->where('id', $deposit->id)->update([
                    'status' => 'failed',
                    'last_error' => mb_substr($e instanceof ReleaseException && $e->failures ? implode(' ', $e->failures) : 'The deposit failed.', 0, 2000),
                    'updated_at' => self::now(),
                ]);

                throw $e;
            }
            DB::table('portable_release_deposit')->where('id', $deposit->id)->update([
                'status' => 'deposited',
                'external_id' => $result['external_id'],
                'external_url' => $result['external_url'],
                'last_error' => null,
                'deposited_at' => self::now(),
                'updated_at' => self::now(),
            ]);
        }

        // 3. Permanent: findable DOIs and the links between versions.
        $this->syncDoi($repo, $release->version_doi, $this->versionAttributes($series, $release, $previous), true);
        DB::table('portable_release')->where('id', $releaseId)->update(['doi_state' => 'findable', 'updated_at' => self::now()]);
        if ($previous) {
            $beforePrevious = $this->releasedBefore((int) $series->id, (int) $previous->version_number);
            $this->syncDoi($repo, $previous->version_doi, $this->versionAttributes($series, $previous, $beforePrevious, $release), true);
        }
        $this->syncDoi($repo, $series->concept_doi, $this->conceptAttributes($series, $release), true);

        DB::connection()->transaction(function () use ($series, $releaseId) {
            DB::table('portable_release_series')->where('id', $series->id)->update(['concept_doi_state' => 'findable', 'updated_at' => self::now()]);
            DB::table('portable_release')->where('id', $releaseId)->update(['status' => self::RELEASED, 'released_at' => self::now(), 'updated_at' => self::now()]);
        });
    }

    /** @return string[] what no longer matches the hashes recorded at freeze */
    public function verifyFrozen(object $release): array
    {
        $failures = [];
        foreach (['package.zip' => $release->package_sha256, 'release-manifest.json' => $release->manifest_sha256, 'CHANGELOG.md' => $release->changelog_sha256] as $file => $expected) {
            $path = $release->frozen_path.'/'.$file;
            if (!is_file($path) || !hash_equals($expected, (string) hash_file('sha256', $path))) {
                $failures[] = 'The frozen '.$file.' is missing or has changed since it was frozen.';
            }
        }

        return $failures;
    }

    /** @return string[] why this frozen version may not be disclosed today */
    public function recheck(object $release): array
    {
        $raw = @file_get_contents($release->frozen_path.'/record-ids.json');
        $ids = false === $raw ? null : json_decode($raw, true);
        if (!is_array($ids['record_ids'] ?? null) || !is_array($ids['asset_record_ids'] ?? null)) {
            return ['The frozen record index is missing or unreadable.'];
        }

        return $this->gate->checkRecords(array_map('intval', $ids['record_ids']), array_map('intval', $ids['asset_record_ids']));
    }

    /** Everything that stops this version going public, including what its frozen changelog names. */
    private function disclosureFailures(object $release): array
    {
        $failures = $this->recheck($release);
        if (!$this->publicChanges($release)['changelog_available']) {
            $failures[] = 'The frozen changelog names a withdrawn record that is no longer cleared for public disclosure.';
        }

        return $failures;
    }

    /**
     * The change list as it may be shown today. A withdrawn record that is no
     * longer disclosable is counted, never named. The frozen changelog file
     * cannot be rewritten, so it is held back if it names such a record.
     */
    public function publicChanges(object $release): array
    {
        $changes = json_decode((string) $release->changelog_json, true) ?: [];
        $removed = $changes['removed'] ?? [];
        $listable = array_flip($this->gate->disclosableIds(array_map('intval', array_column($removed, 'id'))));
        $changes['removed'] = array_values(array_filter($removed, function ($r) use ($listable) { return isset($listable[(int) $r['id']]); }));
        $dropped = count($removed) - count($changes['removed']);
        $changes['removed_unlisted'] = (int) ($changes['removed_unlisted'] ?? 0) + $dropped;
        $changes['changelog_available'] = 0 === $dropped;

        return $changes;
    }

    /** Publishing stopped after the permanent DOI went public, and the version may not be disclosed now. */
    private function isStranded(object $release): bool
    {
        return self::APPROVED === $release->status && 'findable' === $release->doi_state
            && [] !== $this->disclosureFailures($release);
    }

    /** A custom selection has no fixed scope, so a new version must keep at least half the last one's records. */
    private function assertSameSelection(object $latest, array $records): void
    {
        $base = $this->readIndex($latest)['records'] ?? null;
        if (null === $base) {
            throw new ReleaseException('Freeze refused.', ['The record index of version '.$latest->version_number.' cannot be read, so this export cannot be shown to cover the same scope.']);
        }
        if (count(array_intersect_key($base, $records)) * 2 < count($base)) {
            throw new ReleaseException('Freeze refused.', ['This export covers a different scope from the series: it keeps fewer than half of the records in version '.$latest->version_number.'. Start a new series for a different selection.']);
        }
    }

    /** The nearest earlier released version: abandoned numbers are skipped in the DOI chain. */
    private function releasedBefore(int $seriesId, int $version): ?object
    {
        return DB::table('portable_release')->where('series_id', $seriesId)->where('status', self::RELEASED)
            ->where('version_number', '<', $version)->orderByDesc('version_number')->first();
    }

    public function release(int $id): object
    {
        $row = DB::table('portable_release')->where('id', $id)->first();
        if (!$row) {
            throw new ReleaseException('Version not found.', ['That version does not exist.']);
        }

        return $row;
    }

    /** This site's public address: AHG setting portable_release_base_url, else the site base URL setting. */
    public static function baseUrl(): string
    {
        $url = (string) DB::table('ahg_settings')->where('setting_key', 'portable_release_base_url')->value('setting_value');
        if ('' === $url) {
            $url = (string) DB::table('setting as s')->join('setting_i18n as i', 'i.id', '=', 's.id')
                ->where('s.name', 'siteBaseUrl')->orderByRaw("i.culture = 'en' DESC")->value('i.value');
        }
        if ('' === $url && class_exists('sfConfig', false)) {
            $url = (string) \sfConfig::get('app_siteBaseUrl', '');
        }

        return rtrim($url, '/');
    }

    public function publicUrl(object $series, ?int $version = null): string
    {
        $base = self::baseUrl();
        $host = rtrim(trim(strtolower((string) parse_url($base, PHP_URL_HOST)), '[]'), '.');
        $isIp = false !== filter_var($host, FILTER_VALIDATE_IP);
        $isPrivate = $isIp
            ? !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
                || (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && 0x64400000 === (ip2long($host) & 0xFFC00000)) // 100.64.0.0/10
            : false === strpos($host, '.') || (bool) preg_match('/\.(local|localhost|internal|\d+)$/', $host);
        if ('' === $host || $isPrivate) {
            throw new ReleaseException('Publish refused.', ['The site base URL (Admin > Settings > Site information, or the AHG setting portable_release_base_url) is not a public address, and a DOI registered against it could never resolve.']);
        }

        return $base.'/index.php/portable-release/'.$series->series_key.($version ? '/v'.$version : '');
    }

    private function driver(object $target): DepositDriver
    {
        switch ($target->target_type) {
            case 'institution': return new InstitutionDepositDriver();
            case 'zenodo': return new ZenodoDepositDriver();
        }

        throw new ReleaseException('Deposit refused.', ['No deposit driver exists for target type '.$target->target_type.'.']);
    }

    /** @return \ahgDoiPlugin\Services\ReleaseDoiService */
    private function doi()
    {
        if (!$this->doi) {
            throw new ReleaseException('Release refused.', ['The DOI plugin (ahgDoiPlugin) is not installed, so release DOIs cannot be registered.']);
        }

        return $this->doi;
    }

    private function syncDoi(?int $repo, string $doi, array $attributes, bool $publish): void
    {
        $result = $this->doi()->sync($repo, $doi, $attributes, $publish);
        if (!$result['ok']) {
            throw new ReleaseException('DOI registration failed.', ['DataCite refused '.$doi.': '.mb_substr((string) $result['error'], 0, 500)]);
        }
    }

    private function baseAttributes(object $series, string $url): array
    {
        $attrs = [
            'titles' => [['title' => $series->title]],
            'creators' => [['name' => $series->creator_name]],
            'publisher' => $series->publisher,
            'publicationYear' => (int) date('Y'),
            'types' => ['resourceTypeGeneral' => 'Dataset', 'resourceType' => 'Portable access copy'],
            'url' => $url,
        ];
        if (!empty($series->description)) {
            $attrs['descriptions'] = [['description' => $series->description, 'descriptionType' => 'Abstract']];
        }
        if (!empty($series->license)) {
            $attrs['rightsList'] = [['rights' => $series->license, 'rightsIdentifier' => $series->license]];
        }

        return $attrs;
    }

    private function versionAttributes(object $series, object $release, ?object $previous, ?object $next = null): array
    {
        $attrs = $this->baseAttributes($series, $this->publicUrl($series, (int) $release->version_number));
        $attrs['version'] = 'v'.$release->version_number;
        $attrs['publicationYear'] = (int) ($release->released_at ? date('Y', strtotime((string) $release->released_at)) : date('Y'));
        $related = [$this->relation($series->concept_doi, 'IsVersionOf')];
        if ($previous) {
            $related[] = $this->relation($previous->version_doi, 'IsNewVersionOf');
        }
        if ($next) {
            $related[] = $this->relation($next->version_doi, 'IsPreviousVersionOf');
        }
        $attrs['relatedIdentifiers'] = $related;

        return $attrs;
    }

    private function conceptAttributes(object $series, object $newest): array
    {
        $attrs = $this->baseAttributes($series, $this->publicUrl($series));
        $attrs['version'] = 'v'.$newest->version_number;
        $dois = DB::table('portable_release')->where('series_id', $series->id)
            ->where(function ($q) use ($newest) { $q->where('status', self::RELEASED)->orWhere('id', $newest->id)->orWhere('doi_state', 'findable'); })
            ->orderBy('version_number')->pluck('version_doi')->all();
        $attrs['relatedIdentifiers'] = array_map(function ($d) { return $this->relation($d, 'HasVersion'); }, $dois);

        return $attrs;
    }

    private function relation(string $doi, string $type): array
    {
        return ['relatedIdentifier' => $doi, 'relatedIdentifierType' => 'DOI', 'relationType' => $type];
    }

    private function diff(?array $old, array $new, array $corrections): array
    {
        $added = $removed = $changed = [];
        if (null !== $old) {
            foreach ($new as $id => $rec) {
                if (!isset($old[$id])) {
                    $added[] = ['id' => $id, 'identifier' => $rec['identifier']];

                    continue;
                }
                $fields = [];
                foreach (array_unique(array_merge(array_keys($old[$id]['fields']), array_keys($rec['fields']))) as $f) {
                    if (($old[$id]['fields'][$f] ?? null) !== ($rec['fields'][$f] ?? null)) {
                        $fields[] = $f;
                    }
                }
                if ([] !== $fields) {
                    sort($fields);
                    $changed[] = ['id' => $id, 'identifier' => $rec['identifier'], 'fields' => $fields];
                }
            }
            foreach ($old as $id => $rec) {
                if (!isset($new[$id])) {
                    $removed[] = ['id' => (int) $id, 'identifier' => $rec['identifier'] ?? null];
                }
            }
        }
        $listable = array_flip($this->gate->disclosableIds(array_column($removed, 'id')));
        $listed = array_values(array_filter($removed, function ($r) use ($listable) { return isset($listable[$r['id']]); }));

        return [
            'first_release' => null === $old,
            'added' => $added,
            'removed' => $listed,
            'removed_unlisted' => count($removed) - count($listed),
            'changed' => $changed,
            'corrections' => array_map(function ($c) {
                return ['type' => $c->correction_type, 'record_ref' => $c->record_ref, 'field' => $c->field_name,
                    'old_value' => $c->old_value, 'new_value' => $c->new_value, 'reason' => $c->reason];
            }, $corrections),
        ];
    }

    private function renderChangelog(object $series, int $version, ?object $previous, array $c, ?string $notes): string
    {
        $line = function ($v) { return trim(preg_replace('/\s+/u', ' ', (string) $v)); };
        $ref = function ($r) use ($line) { return '#'.$r['id'].($r['identifier'] ? ' ('.$line($r['identifier']).')' : ''); };

        $out = '# '.$line($series->title).' - v'.$version."\n\n";
        $out .= $previous ? 'Changes from v'.$previous->version_number.' ('.$previous->version_doi.").\n\n" : "First release.\n\n";
        if ($notes) {
            $out .= "## Release notes\n\n".trim($notes)."\n\n";
        }
        if (!$c['first_release']) {
            $unlisted = (int) $c['removed_unlisted'];
            $out .= "## Summary\n\n- Added: ".count($c['added'])."\n- Withdrawn: ".(count($c['removed']) + $unlisted).($unlisted ? ' ('.$unlisted.' not listed)' : '')."\n- Changed: ".count($c['changed'])."\n\n";
            foreach (['Withdrawn records' => $c['removed'], 'Added records' => $c['added']] as $heading => $rows) {
                if ($rows) {
                    $out .= '## '.$heading."\n\n".implode("\n", array_map(function ($r) use ($ref) { return '- '.$ref($r); }, $rows))."\n\n";
                }
            }
            if ($c['changed']) {
                $out .= "## Changed records\n\n".implode("\n", array_map(function ($r) use ($ref) { return '- '.$ref($r).': '.implode(', ', $r['fields']); }, $c['changed']))."\n\n";
            }
        }
        if ($c['corrections']) {
            $out .= "## Corrections\n\n";
            foreach ($c['corrections'] as $x) {
                $out .= '- **'.$line(self::CORRECTION_TYPES[$x['type']] ?? $x['type']).'**'
                    .($x['record_ref'] ? ' - '.$line($x['record_ref']) : '')
                    .($x['field'] ? ' - '.$line($x['field']) : '')
                    .(('' !== (string) ($x['old_value'] ?? '') || '' !== (string) ($x['new_value'] ?? '')) ? ': was "'.$line($x['old_value']).'", now "'.$line($x['new_value']).'"' : '')
                    .'. '.$line($x['reason'])."\n";
            }
            $out .= "\n";
        }

        return $out;
    }

    private function readIndex(object $release): ?array
    {
        $raw = @file_get_contents($release->frozen_path.'/record-index.json');
        $index = false === $raw ? null : json_decode($raw, true);

        return is_array($index) && is_array($index['records'] ?? null) ? $index : null;
    }

    /** Decides which institution's DataCite account the series uses. */
    private function owningRepository(object $export): ?int
    {
        if (null !== $export->scope_repository_id) {
            return (int) $export->scope_repository_id;
        }
        if ('fonds' !== $export->scope_type || empty($export->scope_slug)) {
            return null;
        }
        $repo = DB::table('slug')->join('information_object as io', 'io.id', '=', 'slug.object_id')
            ->where('slug.slug', $export->scope_slug)->value('io.repository_id');

        return null !== $repo ? (int) $repo : null;
    }

    private function scopeHash(object $export): string
    {
        // A custom scope is its item list, which legitimately changes between
        // versions (that is what a withdrawal is), so only its type is hashed.
        // assertSameSelection() compares the records themselves at freeze.
        return hash('sha256', json_encode([$export->scope_type, $export->scope_slug,
            null === $export->scope_repository_id ? null : (int) $export->scope_repository_id]));
    }

    /** A folder export is zipped, a zip is copied; either way the release owns its own bytes. */
    private function copyPackage(string $source, string $dest): void
    {
        if (is_file($source)) {
            if (!copy($source, $dest)) {
                throw new ReleaseException('Freeze failed.', ['The package could not be copied.']);
            }

            return;
        }
        $base = realpath($source);
        $zip = new \ZipArchive();
        if (false === $base || true !== $zip->open($dest, \ZipArchive::CREATE | \ZipArchive::EXCL)) {
            throw new ReleaseException('Freeze failed.', ['The package folder could not be read.']);
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isLink()) {
                $zip->unchangeAll();
                $zip->close();

                throw new ReleaseException('This package did not pass the disclosure checks.', ['The package folder contains a symbolic link: '.substr($f->getPathname(), strlen($base) + 1)]);
            }
            if ($f->isFile()) {
                $zip->addFile($f->getPathname(), substr($f->getPathname(), strlen($base) + 1));
            }
        }
        if (!$zip->close()) {
            throw new ReleaseException('Freeze failed.', ['The package could not be zipped.']);
        }
    }

    /** Only ever called on a directory this service created in this run. */
    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        @chmod($dir, 0775);
        foreach (new \FilesystemIterator($dir) as $f) {
            @chmod($f->getPathname(), 0664);
            @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    /** Frozen versions live outside the web root: AHG setting portable_release_path, else /var/lib/ahg-portable-releases/<database>. */
    public static function storageRoot(): string
    {
        $path = (string) DB::table('ahg_settings')->where('setting_key', 'portable_release_path')->value('setting_value');
        if ('' === $path) {
            $path = '/var/lib/ahg-portable-releases/'.DB::connection()->getDatabaseName();
        }

        return rtrim($path, '/');
    }

    private static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** A named MySQL lock, held by this connection until released or the run ends. */
    private static function lock(string $name): bool
    {
        $r = DB::selectOne('SELECT GET_LOCK(?, 0) AS l', [DB::connection()->getDatabaseName().':'.$name]);

        return 1 === (int) ($r->l ?? 0);
    }

    private static function unlock(string $name): void
    {
        DB::selectOne('SELECT RELEASE_LOCK(?) AS l', [DB::connection()->getDatabaseName().':'.$name]);
    }
}
