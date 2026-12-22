<?php

namespace AhgPortableExportPlugin\Services\Release;

use AhgPortableExportPlugin\Services\DisclosureGate;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Decides whether a package may become, or remain, a public release (catalogue#322).
 *
 * The export's gate ran when the package was built, and records change
 * afterwards, so every record is judged again against today's state: published
 * (always, whatever the include-unpublished export setting says), not ICIP/TK
 * or ODRL restricted, visible to an anonymous visitor (classification, donor
 * closure, embargo), and no PII redaction whose original file is in the package.
 */
class ReleaseGate
{
    private const STATUS_TYPE_PUBLICATION = 158;
    private const STATUS_PUBLISHED = 160;

    /** @return string[] empty when the package passed */
    public function checkPackage(object $export, array $inspection): array
    {
        $failures = $inspection['problems'];

        if (($export->status ?? '') !== 'completed') {
            $failures[] = 'The export has not completed.';
        }
        if (!self::isPublicKind($export)) {
            $failures[] = 'This export is not a read-only viewer package (an editable copy or a full archive export) and cannot become a public release.';
        }
        // Anonymous visitors never receive originals, and a deposit cannot be recalled.
        $masters = array_filter(array_column($inspection['files'], 'path'), function ($p) { return 0 === strpos($p, 'objects/master/'); });
        if (!empty($export->include_masters) || [] !== $masters) {
            $failures[] = 'The package was built with master files. Build a new export without masters.';
        }

        $summary = json_decode((string) ($export->disclosure_summary ?? ''), true);
        $packaged = $inspection['disclosure'];
        if (!is_array($summary) || !is_array($packaged)) {
            $failures[] = 'The package has no disclosure summary, so it cannot be shown to have passed the checks. Build a new export.';
        } elseif ((int) ($summary['records_included'] ?? -1) !== count($inspection['records'])
            || (int) ($packaged['records_included'] ?? -1) !== count($inspection['records'])) {
            $failures[] = 'The record count does not match the disclosure summary.';
        }

        if ([] === $inspection['records']) {
            $failures[] = 'The package contains no records.';
        }
        $outside = array_diff($inspection['asset_record_ids'], array_keys($inspection['records']));
        if ([] !== $outside) {
            $failures[] = 'The package holds files for records it does not list: '.$this->ids($outside);
        }

        return array_merge($failures, $this->checkRecords(array_keys($inspection['records']), $inspection['asset_record_ids']));
    }

    /**
     * @param int[] $recordIds
     * @param int[] $assetRecordIds records whose files are in the package
     *
     * @return string[]
     */
    public function checkRecords(array $recordIds, array $assetRecordIds): array
    {
        $failures = [];
        $blocked = array_diff($recordIds, $this->disclosableIds($recordIds));
        if ([] !== $blocked) {
            $failures[] = count($blocked).' record(s) are not cleared for public disclosure (unpublished, ICIP/TK, ODRL, embargo, classification or donor closure): '.$this->ids($blocked);
        }
        $redacted = array_intersect($assetRecordIds, $this->redactedIds($assetRecordIds));
        if ([] !== $redacted) {
            $failures[] = count($redacted).' record(s) have PII redactions but their files or file names are in the package: '.$this->ids($redacted);
        }

        return $failures;
    }

    /**
     * @param int[] $ids
     *
     * @return int[] those that may be named publicly today
     */
    public function disclosableIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ([] === $ids) {
            return [];
        }
        $published = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('status')->whereIn('object_id', $chunk)->where('type_id', self::STATUS_TYPE_PUBLICATION)
                ->where('status_id', self::STATUS_PUBLISHED)->pluck('object_id') as $id) {
                $published[] = (int) $id;
            }
        }
        if ([] === $published) {
            return [];
        }
        // A fresh gate for the anonymous visitor (user 0): it memoises, and a CLI run outlives a request.
        return array_values(array_map('intval', (new DisclosureGate(0))->filter($published)));
    }

    /** @return int[] records with an active (not rejected) visual redaction */
    private function redactedIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        try {
            return DB::table('privacy_visual_redaction')->whereIn('object_id', $ids)->where('status', '!=', 'rejected')
                ->distinct()->pluck('object_id')->map(function ($v) { return (int) $v; })->all();
        } catch (\Throwable $e) {
            return []; // the privacy plugin is not installed: there are no redactions
        }
    }

    /** A viewer package for reading; an editable copy or a full archive export is never public. */
    public static function isPublicKind(object $export): bool
    {
        return 'read_only' === ($export->mode ?? null);
    }

    /** The same rule as isPublicKind and the masters check, for export pick lists. */
    public static function whereReleasable($query)
    {
        return $query->where('status', 'completed')->where('mode', 'read_only')
            ->where(function ($q) { $q->whereNull('include_masters')->orWhere('include_masters', 0); });
    }

    private function ids(array $ids): string
    {
        $ids = array_values($ids);

        return implode(', ', array_slice($ids, 0, 20)).(count($ids) > 20 ? ' and '.(count($ids) - 20).' more' : '');
    }
}
