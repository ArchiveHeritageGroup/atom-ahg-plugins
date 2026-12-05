<?php

namespace AhgFtpPlugin\Services;

/**
 * FTP/SFTP service for uploading digital objects.
 *
 * - FTP: Uses PHP ftp_* functions
 * - SFTP: Uses sshpass + sftp/scp commands (ssh2 extension not available)
 */
class FtpService
{
    protected string $protocol;
    protected string $host;
    protected int $port;
    protected string $username;
    protected string $password;
    protected string $remotePath;
    protected string $localDir;
    protected bool $passiveMode;

    /** @var resource|null FTP connection */
    protected $ftpConn = null;

    public function __construct(array $config = [])
    {
        $this->protocol = $config['protocol'] ?? 'sftp';
        $this->host = $config['host'] ?? '';
        $this->port = (int) ($config['port'] ?? ($this->protocol === 'sftp' ? 22 : 21));
        $this->username = $config['username'] ?? '';
        $this->password = $config['password'] ?? '';
        $this->remotePath = rtrim($config['remote_path'] ?? '/uploads', '/');
        // 'local' protocol writes straight to a server folder (no FTP/SFTP). The
        // destination is the disk path (falls back to remote_path when unset).
        $this->localDir = rtrim($config['disk_path'] ?? ($config['remote_path'] ?? '/uploads'), '/');
        $this->passiveMode = ($config['passive_mode'] ?? 'true') === 'true' || $config['passive_mode'] === true;
    }

    /**
     * Create instance from ahg_settings.
     */
    public static function fromSettings(): self
    {
        $get = function ($key, $default = '') {
            try {
                $row = \Illuminate\Database\Capsule\Manager::table('ahg_settings')
                    ->where('setting_key', $key)
                    ->value('setting_value');

                return $row !== null ? $row : $default;
            } catch (\Exception $e) {
                return $default;
            }
        };

        return new self([
            'protocol' => $get('ftp_protocol', 'sftp'),
            'host' => $get('ftp_host', ''),
            'port' => $get('ftp_port', '22'),
            'username' => $get('ftp_username', ''),
            'password' => $get('ftp_password', ''),
            'remote_path' => $get('ftp_remote_path', '/uploads'),
            'disk_path' => $get('ftp_disk_path', ''),
            'passive_mode' => $get('ftp_passive_mode', 'true'),
        ]);
    }

    /**
     * Is the service configured enough to use? Local mode needs only a disk
     * path; FTP/SFTP need a host.
     */
    public function isConfigured(): bool
    {
        if ($this->protocol === 'local') {
            return $this->localDir !== '';
        }

        return $this->host !== '';
    }

    /**
     * Test connectivity. Returns ['success' => bool, 'message' => string].
     */
    public function testConnection(): array
    {
        if ($this->protocol === 'local') {
            return $this->testLocal();
        }

        if (empty($this->host)) {
            return ['success' => false, 'message' => 'Host is not configured'];
        }

        if ($this->protocol === 'sftp') {
            return $this->testSftp();
        }

        return $this->testFtp();
    }

    /**
     * Upload a local file to the remote server.
     */
    public function upload(string $localPath, string $remoteFilename, string $relativeDir = ''): array
    {
        $remoteFilename = $this->sanitizeFilename($remoteFilename);
        if ($remoteFilename === '') {
            return ['success' => false, 'message' => 'Invalid filename'];
        }

        $rel = $relativeDir !== '' ? $this->sanitizeRelativePath($relativeDir) : '';
        if ($relativeDir !== '' && $rel === '') {
            return ['success' => false, 'message' => 'Invalid folder path'];
        }

        if ($this->protocol === 'local') {
            return $this->localUpload($localPath, $remoteFilename, $rel);
        }

        $remoteFull = $this->remotePath . ($rel !== '' ? '/' . $rel : '') . '/' . $remoteFilename;

        if ($this->protocol === 'sftp') {
            return $this->sftpUpload($localPath, $remoteFull);
        }

        return $this->ftpUpload($localPath, $remoteFull);
    }

    /**
     * List files in the remote directory.
     *
     * @return array ['success' => bool, 'files' => [['name', 'size', 'modified'], ...]]
     */
    public function listFiles(): array
    {
        if ($this->protocol === 'local') {
            return $this->localListFiles();
        }

        if (empty($this->host)) {
            return ['success' => false, 'message' => 'Host is not configured', 'files' => []];
        }

        if ($this->protocol === 'sftp') {
            return $this->sftpListFiles();
        }

        return $this->ftpListFiles();
    }

    /**
     * Delete a file from the remote server.
     */
    public function deleteFile(string $filename): array
    {
        $filename = $this->sanitizeFilename($filename);
        if ($filename === '') {
            return ['success' => false, 'message' => 'Invalid filename'];
        }

        if ($this->protocol === 'local') {
            return $this->localDelete($filename);
        }

        $remoteFull = $this->remotePath . '/' . $filename;

        if ($this->protocol === 'sftp') {
            return $this->sftpDelete($remoteFull);
        }

        return $this->ftpDelete($remoteFull);
    }

    /**
     * Disconnect active FTP connections.
     */
    public function disconnect(): void
    {
        if ($this->ftpConn) {
            @ftp_close($this->ftpConn);
            $this->ftpConn = null;
        }
    }

    /**
     * Get the configured remote path (for display in templates).
     */
    public function getRemotePath(): string
    {
        // For local mode the path shown to users (CSV digitalObjectPath) is the
        // real disk folder; for FTP/SFTP it's the remote path.
        return $this->protocol === 'local' ? $this->localDir : $this->remotePath;
    }

    /**
     * Delete every file in the upload folder. Reuses listFiles()/deleteFile()
     * so it works for local, SFTP and FTP. Returns the count deleted.
     */
    public function clearAll(): array
    {
        $list = $this->listFiles();
        if (empty($list['success'])) {
            return ['success' => false, 'message' => $list['message'] ?? 'Could not list files', 'deleted' => 0];
        }
        $deleted = 0;
        $failed = 0;
        foreach (($list['files'] ?? []) as $f) {
            $name = is_array($f) ? ($f['name'] ?? '') : $f;
            if ($name === '') {
                continue;
            }
            $r = $this->deleteFile($name);
            if (!empty($r['success'])) {
                $deleted++;
            } else {
                $failed++;
            }
        }

        return ['success' => true, 'deleted' => $deleted, 'failed' => $failed, 'message' => $deleted . ' file(s) deleted' . ($failed ? ", {$failed} failed" : '')];
    }

    // =========================================================================
    // Local mode (no FTP/SFTP — write straight to a server folder)
    // =========================================================================

    protected function testLocal(): array
    {
        $dir = $this->localDir;
        if ($dir === '') {
            return ['success' => false, 'message' => 'Server disk path is not configured'];
        }
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return ['success' => false, 'message' => "Folder does not exist and could not be created: {$dir}"];
        }
        if (!is_writable($dir)) {
            return ['success' => false, 'message' => "Folder is not writable by the web server: {$dir}"];
        }
        $n = count(glob($dir . '/*') ?: []);

        return ['success' => true, 'message' => "Local folder ready: {$dir} ({$n} file(s))."];
    }

    protected function localUpload(string $localPath, string $filename, string $relativeDir = ''): array
    {
        if ($this->localDir === '') {
            return ['success' => false, 'message' => 'Server disk path is not configured'];
        }
        $dir = $this->localDir . ($relativeDir !== '' ? '/' . $relativeDir : '');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return ['success' => false, 'message' => "Cannot create folder: {$dir}"];
        }
        $dest = $dir . '/' . $filename;
        if (!@copy($localPath, $dest)) {
            return ['success' => false, 'message' => "Failed to write file to {$dir} (check permissions)"];
        }
        @chmod($dest, 0664);

        return ['success' => true, 'message' => 'File saved to the server folder'];
    }

    protected function localListFiles(): array
    {
        $dir = $this->localDir;
        if ($dir === '' || !is_dir($dir)) {
            return ['success' => true, 'files' => []];
        }
        // Files in subfolders are listed by their path ("folder/file.jpg"): a folder
        // upload used to vanish from the list because only the top level was read.
        // Hidden folders (a watched folder's .processed and .failed) are skipped, and
        // so is _trash, where a PDF combine parks its source pages until the purge.
        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                fn ($f) => '.' !== substr($f->getFilename(), 0, 1) && !($f->isDir() && '_trash' === $f->getFilename())
            )
        );
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $files[] = [
                'name' => ltrim(substr($f->getPathname(), strlen($dir)), '/'),
                'size' => (int) $f->getSize(),
                'modified' => date('M d H:i', (int) $f->getMTime()),
            ];
        }
        usort($files, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return ['success' => true, 'files' => $files];
    }

    protected function localDelete(string $filename): array
    {
        // Names may now include a subfolder; nothing may point outside the folder.
        if ('' === $filename || '/' === $filename[0] || preg_match('#(^|/)\.\.(/|$)#', $filename)) {
            return ['success' => false, 'message' => 'Invalid file name'];
        }
        $dest = $this->localDir . '/' . $filename;
        if (!is_file($dest)) {
            return ['success' => false, 'message' => 'File not found'];
        }
        if (!@unlink($dest)) {
            return ['success' => false, 'message' => 'Delete failed (check permissions)'];
        }

        return ['success' => true, 'message' => 'File deleted successfully'];
    }

    // =========================================================================
    // FTP methods (PHP ftp_* functions)
    // =========================================================================

    protected function connectFtp(): array
    {
        $conn = @ftp_connect($this->host, $this->port, 10);
        if (!$conn) {
            return ['success' => false, 'message' => "Cannot connect to {$this->host}:{$this->port}"];
        }

        if (!@ftp_login($conn, $this->username, $this->password)) {
            @ftp_close($conn);

            return ['success' => false, 'message' => 'FTP login failed — check credentials'];
        }

        if ($this->passiveMode) {
            ftp_pasv($conn, true);
        }

        $this->ftpConn = $conn;

        return ['success' => true, 'message' => 'Connected'];
    }

    protected function testFtp(): array
    {
        $result = $this->connectFtp();
        if (!$result['success']) {
            return $result;
        }

        // Try listing remote path to verify it exists
        $list = @ftp_nlist($this->ftpConn, $this->remotePath);
        $this->disconnect();

        if ($list === false) {
            return ['success' => false, 'message' => "Connected but remote path '{$this->remotePath}' is not accessible"];
        }

        return ['success' => true, 'message' => 'Connection successful! Remote path accessible. ' . count($list) . ' file(s) found.'];
    }

    protected function ftpUpload(string $localPath, string $remoteFull): array
    {
        $result = $this->connectFtp();
        if (!$result['success']) {
            return $result;
        }

        $ok = @ftp_put($this->ftpConn, $remoteFull, $localPath, FTP_BINARY);
        $this->disconnect();

        if (!$ok) {
            return ['success' => false, 'message' => 'FTP upload failed'];
        }

        return ['success' => true, 'message' => 'File uploaded successfully'];
    }

    protected function ftpListFiles(string $relativeDir = ''): array
    {
        $result = $this->connectFtp();
        if (!$result['success']) {
            return ['success' => false, 'message' => $result['message'], 'files' => []];
        }

        $path = $this->remotePath.('' !== $relativeDir ? '/'.$relativeDir : '');
        $rawList = @ftp_rawlist($this->ftpConn, $path);
        $this->disconnect();

        if ($rawList === false) {
            return ['success' => false, 'message' => 'Cannot list remote directory', 'files' => []];
        }

        $files = [];
        foreach ($rawList as $line) {
            // Skip directories (lines starting with 'd')
            if (str_starts_with($line, 'd')) {
                continue;
            }

            // Parse Unix-style: -rw-r--r-- 1 user group 12345 Jan  1 12:00 filename
            if (preg_match('/^\S+\s+\d+\s+\S+\s+\S+\s+(\d+)\s+(\w+\s+\d+\s+[\d:]+)\s+(.+)$/', $line, $m)) {
                $name = trim($m[3]);
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $files[] = [
                    'name' => $name,
                    'size' => (int) $m[1],
                    'modified' => $m[2],
                ];
            }
        }

        return ['success' => true, 'files' => $files];
    }

    protected function ftpDelete(string $remoteFull): array
    {
        $result = $this->connectFtp();
        if (!$result['success']) {
            return $result;
        }

        $ok = @ftp_delete($this->ftpConn, $remoteFull);
        $this->disconnect();

        if (!$ok) {
            return ['success' => false, 'message' => 'FTP delete failed'];
        }

        return ['success' => true, 'message' => 'File deleted successfully'];
    }

    // =========================================================================
    // SFTP methods (sshpass + sftp/scp commands)
    // =========================================================================

    /**
     * Build sshpass prefix for SFTP commands.
     */
    protected function sshpassPrefix(): string
    {
        $escaped = escapeshellarg($this->password);

        return "sshpass -p {$escaped}";
    }

    /**
     * Common SSH options (disable host key checking for internal use).
     */
    protected function sshOpts(): string
    {
        return '-o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null -o ConnectTimeout=10';
    }

    protected function testSftp(): array
    {
        $prefix = $this->sshpassPrefix();
        $opts = $this->sshOpts();
        $userHost = escapeshellarg($this->username . '@' . $this->host);
        $port = (int) $this->port;
        $remotePath = escapeshellarg($this->remotePath);

        $cmd = "{$prefix} sftp -P {$port} {$opts} {$userHost} 2>&1 <<'SFTPEOF'
ls {$this->sftpQuote($this->remotePath)}
bye
SFTPEOF";

        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0) {
            $error = implode(' ', $output);
            if (stripos($error, 'Permission denied') !== false) {
                return ['success' => false, 'message' => 'SFTP authentication failed — check credentials'];
            }
            if (stripos($error, 'Connection refused') !== false) {
                return ['success' => false, 'message' => "Connection refused on {$this->host}:{$port}"];
            }

            return ['success' => false, 'message' => 'SFTP connection failed: ' . $error];
        }

        return ['success' => true, 'message' => 'SFTP connection successful! Remote path accessible.'];
    }

    protected function sftpUpload(string $localPath, string $remoteFull): array
    {
        $prefix = $this->sshpassPrefix();
        $opts = $this->sshOpts();
        $port = (int) $this->port;
        $local = escapeshellarg($localPath);
        $target = escapeshellarg($this->username . '@' . $this->host . ':' . $remoteFull);

        $cmd = "{$prefix} scp -P {$port} {$opts} {$local} {$target} 2>&1";

        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0) {
            return ['success' => false, 'message' => 'SFTP upload failed: ' . implode(' ', $output)];
        }

        return ['success' => true, 'message' => 'File uploaded successfully'];
    }

    protected function sftpListFiles(string $relativeDir = ''): array
    {
        $prefix = $this->sshpassPrefix();
        $opts = $this->sshOpts();
        $port = (int) $this->port;
        $userHost = escapeshellarg($this->username . '@' . $this->host);

        // sanitizeRelativePath has already rejected traversal, but this value is
        // interpolated into a shell heredoc, so anything outside a plain path
        // segment is dropped rather than trusted.
        $rel = preg_replace('#[^A-Za-z0-9._/\\-]#', '', $relativeDir);
        $listPath = $this->remotePath.('' !== $rel ? '/'.$rel : '');
        $remotePath = escapeshellarg($listPath);

        $cmd = "{$prefix} sftp -P {$port} {$opts} {$userHost} 2>/dev/null <<'SFTPEOF'\nls -l {$this->sftpQuote($listPath)}\nbye\nSFTPEOF";

        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0) {
            return ['success' => false, 'message' => 'Cannot list remote directory', 'files' => []];
        }

        $files = [];
        foreach ($output as $line) {
            $line = trim($line);
            // Skip non-listing lines (sftp prompts, blank, directories)
            if (empty($line) || str_starts_with($line, 'sftp>') || str_starts_with($line, 'd')) {
                continue;
            }

            // Parse: -rw-r--r--    ? 1005  1005  12345 Jan  1 12:00 /uploads/filename
            // Link count may be a number or '?' depending on SFTP server
            if (preg_match('/^-\S+\s+\S+\s+\S+\s+\S+\s+(\d+)\s+(\w+\s+\d+\s+[\d:]+)\s+(.+)$/', $line, $m)) {
                $name = basename(trim($m[3]));
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $files[] = [
                    'name' => $name,
                    'size' => (int) $m[1],
                    'modified' => $m[2],
                ];
            }
        }

        return ['success' => true, 'files' => $files];
    }

    protected function sftpDelete(string $remoteFull): array
    {
        $prefix = $this->sshpassPrefix();
        $opts = $this->sshOpts();
        $port = (int) $this->port;
        $userHost = escapeshellarg($this->username . '@' . $this->host);

        $cmd = "{$prefix} sftp -P {$port} {$opts} {$userHost} 2>&1 <<'SFTPEOF'\nrm {$this->sftpQuote($remoteFull)}\nbye\nSFTPEOF";

        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        $outputStr = implode(' ', $output);
        if (stripos($outputStr, 'No such file') !== false || stripos($outputStr, 'Couldn\'t') !== false) {
            return ['success' => false, 'message' => 'SFTP delete failed: ' . $outputStr];
        }

        if ($exitCode !== 0) {
            return ['success' => false, 'message' => 'SFTP delete failed: ' . $outputStr];
        }

        return ['success' => true, 'message' => 'File deleted successfully'];
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Sanitize filename — basename only, reject traversal attempts.
     */
    /**
     * Quote a path for an sftp batch line. The heredoc delimiter is quoted, so the
     * shell expands nothing; sftp itself still globs and splits on spaces, so the
     * path goes in double quotes and anything that could end or escape them is refused.
     */
    protected function sftpQuote(string $path): string
    {
        if (preg_match('/["\\\\\r\n\0*?\[\]]/', $path)) {
            throw new \InvalidArgumentException('Unsupported character in remote path');
        }

        return '"'.$path.'"';
    }

    protected function sanitizeFilename(string $filename): string
    {
        $filename = basename($filename);
        // Reject if it contains path traversal patterns
        if (str_contains($filename, '..') || str_contains($filename, "\0")) {
            return '';
        }
        // Reject hidden files
        if (str_starts_with($filename, '.')) {
            return '';
        }

        return $filename;
    }

    /**
     * Sanitize a relative directory path (for folder uploads). Strips traversal,
     * hidden/empty segments and unsafe characters; returns a safe relative path
     * like "MyFolder/sub" or '' if nothing valid remains.
     */
    /**
     * Which of these files the destination already has.
     *
     * Answers for a whole batch in one request. The alternative - the client
     * asking once per file - is 532 round trips before a single byte is sent,
     * which is the problem this is meant to relieve rather than add to.
     *
     * $items is a list of ['name' => string, 'dir' => string, 'size' => int].
     * Returns the indexes that already exist, so the caller can skip exactly
     * those and upload the rest.
     *
     * A file counts as present only when the SIZE MATCHES TOO. Name alone would
     * skip a half-written file from an interrupted run and call the collection
     * complete, which is the worst outcome available here: silent, and only
     * discovered when someone opens the record. A size mismatch is treated as
     * absent so the file is re-sent and overwritten.
     */
    public function existing(array $items): array
    {
        $present = [];

        // Group by directory so each one is listed once, however many files it
        // holds. Directory listing is the expensive call on FTP and SFTP.
        $byDir = [];

        foreach ($items as $i => $item) {
            $dir = $this->sanitizeRelativePath((string) ($item['dir'] ?? ''));
            $byDir[$dir][] = $i;
        }

        foreach ($byDir as $dir => $indexes) {
            $sizes = $this->sizesIn($dir);

            if (null === $sizes) {
                // The directory could not be read - it may simply not exist yet.
                // Skip nothing: uploading a file that turns out to be there is
                // recoverable, not uploading one that is not is data loss.
                continue;
            }

            foreach ($indexes as $i) {
                $name = (string) ($items[$i]['name'] ?? '');
                $size = (int) ($items[$i]['size'] ?? -1);

                if ('' !== $name && isset($sizes[$name]) && $sizes[$name] === $size) {
                    $present[] = $i;
                }
            }
        }

        return $present;
    }

    /**
     * filename => size for one directory, or null if it cannot be read.
     */
    protected function sizesIn(string $relativeDir): ?array
    {
        if ('local' === $this->protocol) {
            $dir = $this->localDir.('' !== $relativeDir ? '/'.$relativeDir : '');

            if (!is_dir($dir)) {
                return null;
            }

            $sizes = [];

            foreach (scandir($dir) ?: [] as $f) {
                if ('.' === $f || '..' === $f) {
                    continue;
                }

                $path = $dir.'/'.$f;

                if (is_file($path)) {
                    $sizes[$f] = (int) @filesize($path);
                }
            }

            return $sizes;
        }

        // FTP and SFTP: reuse the existing listing, which reports name and size.
        try {
            $listed = 'sftp' === $this->protocol ? $this->sftpListFiles($relativeDir) : $this->ftpListFiles($relativeDir);
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return null;
        }

        if (empty($listed['success'])) {
            return null;
        }

        $sizes = [];

        foreach ($listed['files'] ?? [] as $f) {
            if (isset($f['name'])) {
                $sizes[$f['name']] = (int) ($f['size'] ?? -1);
            }
        }

        return $sizes;
    }

    protected function sanitizeRelativePath(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $seg) {
            $seg = trim($seg);
            if ($seg === '' || $seg === '.' || $seg === '..' || str_contains($seg, "\0")) {
                continue;
            }
            $seg = preg_replace('/[^A-Za-z0-9 ._-]/', '_', $seg);
            if ($seg === '' || str_starts_with($seg, '.')) {
                continue;
            }
            $parts[] = $seg;
        }

        return implode('/', $parts);
    }

    /**
     * Format bytes into human-readable size.
     */
    public static function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = $bytes > 0 ? floor(log($bytes, 1024)) : 0;
        $pow = min($pow, count($units) - 1);

        return round($bytes / pow(1024, $pow), $precision) . ' ' . $units[$pow];
    }
}
