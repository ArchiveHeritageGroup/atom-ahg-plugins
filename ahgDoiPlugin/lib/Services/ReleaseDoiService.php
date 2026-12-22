<?php

namespace ahgDoiPlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * ReleaseDoiService - DOIs for versioned releases of a collection (catalogue#322,
 * port of Heratio #1586).
 *
 * ahg_doi holds one DOI per description, so a release series (one concept DOI
 * plus one DOI per version) is tracked by the Portable Export release tables,
 * and only the DataCite conversation lives here, on this plugin's DataCite
 * settings (Admin > DOI settings).
 *
 * Every call is an idempotent upsert, so a publish that failed half way can be
 * run again. Without $publish the DOI stays a draft, which DataCite lets you
 * delete; a findable DOI is permanent.
 */
class ReleaseDoiService extends DoiService
{
    /** @return string|null why releases cannot register DOIs with this configuration */
    public function unconfigured(?object $config): ?string
    {
        if (!$config || empty($config->datacite_prefix) || empty($config->datacite_repo_id) || empty($config->datacite_password)) {
            return 'DataCite is not set up for this repository (DOI settings: prefix, repository ID and password), so a release DOI cannot be registered.';
        }

        return null;
    }

    public function conceptDoi(object $config, string $seriesKey): string
    {
        return rtrim((string) $config->datacite_prefix, '/').'/portable.'.strtolower($seriesKey);
    }

    public function versionDoi(string $conceptDoi, int $version): string
    {
        return $conceptDoi.'.v'.$version;
    }

    /**
     * DataCite's own view of a DOI: draft, registered or findable, or null if it
     * does not exist. A crash can leave a DOI public before the local row says so.
     *
     * @return array{ok:bool, state:?string, error:?string}
     */
    public function remoteState(?int $repositoryId, string $doi): array
    {
        $config = $this->getConfig($repositoryId);
        if ($problem = $this->unconfigured($config)) {
            return ['ok' => false, 'state' => null, 'error' => $problem];
        }
        $r = $this->request($config, 'GET', '/dois/'.$this->path($doi));
        if (404 === $r['status']) {
            return ['ok' => true, 'state' => null, 'error' => null];
        }
        if (200 !== $r['status']) {
            return ['ok' => false, 'state' => null, 'error' => 'HTTP '.$r['status']];
        }
        $state = $r['body']['data']['attributes']['state'] ?? null;

        return is_string($state)
            ? ['ok' => true, 'state' => $state, 'error' => null]
            : ['ok' => false, 'state' => null, 'error' => 'DataCite did not report a state.'];
    }

    /** @return array{ok:bool, error:?string} */
    public function sync(?int $repositoryId, string $doi, array $attributes, bool $publish): array
    {
        $config = $this->getConfig($repositoryId);
        if ($problem = $this->unconfigured($config)) {
            return ['ok' => false, 'error' => $problem];
        }
        $attributes['doi'] = $doi;
        unset($attributes['event']);
        if ($publish) {
            $attributes['event'] = 'publish';
        }
        $payload = json_encode(['data' => ['id' => $doi, 'type' => 'dois', 'attributes' => $attributes]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $existing = $this->request($config, 'GET', '/dois/'.$this->path($doi));
        if (200 !== $existing['status'] && 404 !== $existing['status']) {
            return ['ok' => false, 'error' => 'HTTP '.$existing['status'].$this->detail($existing)];
        }
        $r = 200 === $existing['status']
            ? $this->request($config, 'PUT', '/dois/'.$this->path($doi), $payload)
            : $this->request($config, 'POST', '/dois', $payload);
        $ok = $r['status'] >= 200 && $r['status'] < 300;

        try {
            DB::table('ahg_doi_log')->insert([
                'doi_id' => null, 'information_object_id' => null, 'action' => 'release_'.($publish ? 'publish' : 'draft'),
                'status_before' => null, 'status_after' => $ok ? ($publish ? 'findable' : 'draft') : 'failed',
                'details' => json_encode(['doi' => $doi, 'http' => $r['status']]), 'performed_by' => null, 'performed_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // the log is a convenience; its shape differs on older installs
        }

        return ['ok' => $ok, 'error' => $ok ? null : 'HTTP '.$r['status'].$this->detail($r)];
    }

    private function path(string $doi): string
    {
        return str_replace('%2F', '/', rawurlencode($doi));
    }

    /** DataCite's own error titles, which name the field at fault and echo nothing secret. */
    private function detail(array $r): string
    {
        $titles = array_filter(array_map(function ($e) { return is_array($e) ? ($e['title'] ?? null) : null; }, (array) ($r['body']['errors'] ?? [])));

        return $titles ? ': '.mb_substr(implode('; ', $titles), 0, 300) : '';
    }

    /** @return array{status:int, body:array} */
    private function request(object $config, string $method, string $path, ?string $body = null): array
    {
        $ch = curl_init(rtrim((string) ($config->datacite_url ?: 'https://api.datacite.org'), '/').$path);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Content-Type: application/vnd.api+json', 'Accept: application/vnd.api+json'],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERPWD => $config->datacite_repo_id.':'.$config->datacite_password,
        ];
        if (null !== $body) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $status = false === $response ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => (array) json_decode((string) $response, true)];
    }
}
