<?php

namespace AhgIngestPlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * This plugin's side of the framework's IngestGateway: the only way other
 * plugins (ahgSharePointPlugin) reach the ingest pipeline and its tables.
 * Registered in ahgIngestPluginConfiguration::initialize(). The ingest services
 * are loaded on first use, so registering costs one small file per request.
 */
class IngestGatewayService implements \AtomFramework\Contracts\IngestGatewayInterface
{
    private ?IngestService $ingest = null;
    private ?IngestCommitService $commit = null;

    private function ingest(): IngestService
    {
        if (null === $this->ingest) {
            require_once __DIR__.'/IngestService.php';
            $this->ingest = new IngestService();
        }

        return $this->ingest;
    }

    private function commit(): IngestCommitService
    {
        if (null === $this->commit) {
            require_once __DIR__.'/IngestService.php';
            require_once __DIR__.'/IngestCommitService.php';
            $this->commit = new IngestCommitService();
        }

        return $this->commit;
    }

    public function createSession(int $userId, array $config): int
    {
        $id = (int) $this->ingest()->createSession($userId, $config);

        $source = array_intersect_key($config, array_flip(['source', 'source_id', 'source_metadata']));
        if (isset($source['source_metadata']) && is_array($source['source_metadata'])) {
            $source['source_metadata'] = json_encode($source['source_metadata'], JSON_UNESCAPED_SLASHES);
        }
        if ($source) {
            $this->ingest()->updateSession($id, $source);
        }

        return $id;
    }

    public function getSession(int $sessionId): ?object
    {
        return $this->ingest()->getSession($sessionId);
    }

    public function updateSession(int $sessionId, array $data): void
    {
        $this->ingest()->updateSession($sessionId, $data);
    }

    public function setStatus(int $sessionId, string $status): void
    {
        $this->ingest()->updateSessionStatus($sessionId, $status);
    }

    public function addFile(int $sessionId, array $file): int
    {
        $path = (string) ($file['path'] ?? '');
        if ('' === $path) {
            throw new \InvalidArgumentException('addFile needs a path');
        }

        return (int) DB::table('ingest_file')->insertGetId([
            'session_id' => $sessionId,
            'file_type' => $file['file_type'] ?? 'sharepoint',
            'original_name' => $file['original_name'] ?? basename($path),
            'stored_path' => $path,
            'file_size' => $file['size'] ?? (is_file($path) ? filesize($path) : 0),
            'mime_type' => $file['mime_type'] ?? null,
            'status' => 'pending',
            'source_hash' => is_file($path) ? hash_file('sha256', $path) : null,
            'sidecar_json' => isset($file['sidecar']) ? json_encode($file['sidecar'], JSON_UNESCAPED_SLASHES) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function parseRows(int $sessionId): int
    {
        return (int) $this->ingest()->parseRows($sessionId);
    }

    public function startJob(int $sessionId, bool $runNow = false): int
    {
        $commit = $this->commit();
        $jobId = (int) $commit->startJob($sessionId);
        if ($commit->jobWasExisting) {
            return $jobId;
        }
        if ($runNow) {
            $commit->executeJob($jobId);
        } else {
            self::launch($jobId);
        }

        return $jobId;
    }

    /** Run `ingest:commit` for a job in the background (also used by the wizard's commit step). */
    public static function launch(int $jobId): void
    {
        require_once __DIR__.'/IngestService.php';
        $atomRoot = \sfConfig::get('sf_root_dir');
        $logFile = IngestService::workDir().'/job_'.$jobId.'.log';

        // CliTask: `php symfony` has no ingest tasks on a stock ProjectConfiguration.
        $cli = class_exists('\AtomFramework\Services\CliTask')
            ? \AtomFramework\Services\CliTask::command($atomRoot)
            : 'php '.escapeshellarg($atomRoot.'/symfony');
        exec(sprintf('nohup %s ingest:commit --job-id=%d > %s 2>&1 &', $cli, $jobId, escapeshellarg($logFile)));
    }

    public function getJob(int $jobId): ?object
    {
        return DB::table('ingest_job')->where('id', $jobId)->first();
    }

    public function createdRecordIds(int $jobId): array
    {
        $sessionId = DB::table('ingest_job')->where('id', $jobId)->value('session_id');
        if (!$sessionId) {
            return [];
        }

        return DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->whereNotNull('created_atom_id')
            ->orderBy('row_number')
            ->pluck('created_atom_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    public function targetFields(string $standard = 'isadg'): array
    {
        require_once __DIR__.'/IngestService.php';

        return IngestService::getTargetFields($standard);
    }

    public function workDir(string $sub = ''): string
    {
        require_once __DIR__.'/IngestService.php';

        return IngestService::workDir($sub);
    }
}
