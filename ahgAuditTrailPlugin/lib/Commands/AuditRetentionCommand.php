<?php

namespace AtomFramework\Console\Commands\AuditTrail;

use AtomFramework\Console\BaseCommand;
use AtoM\Framework\Plugins\AuditTrail\Services\ChainedAuditWriter;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Delete audit entries older than the retention period set on the Audit Trail
 * Settings page. Nothing is deleted unless retention is switched on there (or
 * --days is given) and --apply is passed; without --apply it only reports.
 *
 * ahg_audit_log is hash-chained, so only a run of its oldest entries is deleted
 * and the cut point is recorded first (ChainedAuditWriter::cutBefore): audit:chain
 * then verifies the remaining entries from there. The purge itself is written to
 * the chain as an audit entry.
 */
class AuditRetentionCommand extends BaseCommand
{
    protected string $name = 'audit:retention';
    protected string $description = 'Delete audit entries older than the retention period';
    protected string $detailedDescription = <<<'EOF'
    Deletes audit trail entries (ahg_audit_log, ahg_audit_authentication,
    ahg_audit_access) older than the retention period on the Audit Trail
    Settings page. Without --apply it only reports what would be deleted.

    Options:
      --apply            Delete (default: report only)
      --days=N           Use N days instead of the setting (also when retention is off)
      --export=DIR       First write the deleted rows to DIR as gzipped JSON lines
      --batch=5000       Rows per delete

    Schedule (daily):
      15 2 * * * cd /path/to/atom && php atom-framework/bin/atom audit:retention --apply
    EOF;

    private const PLAIN_TABLES = ['ahg_audit_authentication', 'ahg_audit_access'];

    protected function configure(): void
    {
        $this->addOption('apply', null, 'Delete (default: report only)');
        $this->addOption('days', null, 'Retention in days, instead of the setting');
        $this->addOption('export', null, 'Directory for a gzipped JSON-lines copy of the deleted rows');
        $this->addOption('batch', null, 'Rows per delete', '5000');
    }

    protected function handle(): int
    {
        require_once __DIR__ . '/../Services/AuditSigner.php';
        require_once __DIR__ . '/../Services/ChainedAuditWriter.php';

        $days = $this->retentionDays();
        if (null === $days) {
            return 0;
        }
        $apply = $this->hasOption('apply');
        $batch = max(100, (int) $this->option('batch', '5000'));
        $cutoff = date('Y-m-d H:i:s', time() - 86400 * $days);
        $exportDir = $this->option('export');
        if ($apply && $exportDir) {
            if (!is_dir($exportDir) || !is_writable($exportDir)) {
                $this->error("Export directory {$exportDir} does not exist or is not writable.");

                return 1;
            }
        }

        $this->info(sprintf('Retention %d days: entries before %s%s.', $days, $cutoff, $apply ? '' : ' (report only, add --apply to delete)'));

        // ahg_audit_log: the chained run up to the first entry that is kept.
        $through = $this->chainCutId($cutoff);
        $counts = [];
        $counts['ahg_audit_log'] = $through ? DB::table('ahg_audit_log')->where('id', '<=', $through)->where('created_at', '<', $cutoff)->count() : 0;
        foreach (self::PLAIN_TABLES as $t) {
            $counts[$t] = $this->hasTable($t) ? DB::table($t)->where('created_at', '<', $cutoff)->count() : 0;
        }
        foreach ($counts as $t => $n) {
            $this->line(sprintf('  %-26s %s to delete', $t, number_format($n)));
        }
        if (!$apply || 0 === array_sum($counts)) {
            return 0;
        }

        $stamp = date('Ymd-His');
        $deleted = [];
        if ($counts['ahg_audit_log'] > 0) {
            $old = ChainedAuditWriter::cutBefore($through);
            $q = fn () => DB::table('ahg_audit_log')->where('id', '<=', $through)->where('created_at', '<', $cutoff);
            try {
                $deleted['ahg_audit_log'] = $this->deleteInBatches('ahg_audit_log', $q, $batch, $exportDir, $stamp);
            } catch (\Throwable $e) {
                // Nothing deleted: put the cut point back so no entry goes unverified.
                if ($q()->count() === $counts['ahg_audit_log']) {
                    ChainedAuditWriter::restoreCut($old);
                }
                $this->error('Deleting from ahg_audit_log failed: ' . $e->getMessage());

                return 1;
            }
        }
        foreach (self::PLAIN_TABLES as $t) {
            if ($counts[$t] > 0) {
                $deleted[$t] = $this->deleteInBatches($t, fn () => DB::table($t)->where('created_at', '<', $cutoff), $batch, $exportDir, $stamp);
            }
        }

        ChainedAuditWriter::append([
            'action' => 'retention_purge',
            'entity_type' => 'ahg_audit_log',
            'username' => 'system',
            'module' => 'auditTrail',
            'action_name' => 'retention',
            'status' => 'success',
            'metadata' => ['retention_days' => $days, 'cutoff' => $cutoff, 'deleted' => $deleted,
                'chain_cut_through_id' => $through ?: null, 'exported_to' => $exportDir ?: null],
        ]);

        foreach ($deleted as $t => $n) {
            $this->success(sprintf('%s: deleted %s', $t, number_format($n)));
        }

        return 0;
    }

    /** Days to keep, or null (after saying why) when nothing should be deleted. */
    private function retentionDays(): ?int
    {
        if ($this->hasOption('days')) {
            $opt = (string) $this->option('days');
            if (!ctype_digit($opt)) {
                $this->error('--days needs a whole number of days, e.g. --days=365');

                return null;
            }
            $days = (int) $opt;
        } else {
            $s = DB::table('ahg_audit_settings')->whereIn('setting_key', ['retention_enabled', 'retention_days'])->pluck('setting_value', 'setting_key');
            if (!filter_var($s['retention_enabled'] ?? '0', FILTER_VALIDATE_BOOLEAN)) {
                $this->info('Retention is off (Audit Trail Settings). Nothing deleted.');

                return null;
            }
            $days = (int) ($s['retention_days'] ?? 0);
        }
        if ($days < 1) {
            $this->info('No retention period set (0 days = keep everything). Nothing deleted.');

            return null;
        }

        return $days;
    }

    /**
     * Last ahg_audit_log id that may go: just before the first chained entry that
     * is kept, never the chain tip. 0 when nothing qualifies.
     */
    private function chainCutId(string $cutoff): int
    {
        $state = DB::table('ahg_audit_chain_state')->where('id', 1)->first();
        if (!$state) {
            // Unsealed log: no chain to keep, delete by date.
            return (int) (DB::table('ahg_audit_log')->where('created_at', '<', $cutoff)->max('id') ?? 0);
        }
        $from = (int) ($state->pruned_through_id ?? 0);
        $firstKept = DB::table('ahg_audit_log')->whereNotNull('entry_hash')->where('id', '>', $from)
            ->where('created_at', '>=', $cutoff)->min('id');
        $limit = (int) $state->last_audit_id - 1;
        $through = $firstKept ? min((int) $firstKept - 1, $limit) : $limit;

        return $through > $from ? $through : 0;
    }

    private function deleteInBatches(string $table, callable $query, int $batch, ?string $exportDir, string $stamp): int
    {
        $gz = $exportDir ? gzopen(rtrim($exportDir, '/') . "/audit-retention-{$stamp}-{$table}.jsonl.gz", 'wb9') : null;
        $total = 0;
        try {
            while (true) {
                $rows = $query()->orderBy('id')->limit($batch)->get();
                if ($rows->isEmpty()) {
                    break;
                }
                if ($gz) {
                    foreach ($rows as $r) {
                        gzwrite($gz, json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
                    }
                }
                $total += DB::table($table)->whereIn('id', $rows->pluck('id')->all())->delete();
            }
        } finally {
            if ($gz) {
                gzclose($gz);
            }
        }

        return $total;
    }

    private function hasTable(string $t): bool
    {
        try {
            return DB::getSchemaBuilder()->hasTable($t);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
