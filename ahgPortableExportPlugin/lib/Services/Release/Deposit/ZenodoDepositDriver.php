<?php

namespace AhgPortableExportPlugin\Services\Release\Deposit;

use AhgPortableExportPlugin\Services\Release\ReleaseException;

/**
 * Zenodo deposit API. The release keeps its own DataCite DOI, passed as an
 * existing DOI, so Zenodo does not mint a second one for the same version.
 */
class ZenodoDepositDriver implements DepositDriver
{
    /** The token is only ever sent to these hosts. */
    public const HOSTS = ['zenodo.org', 'sandbox.zenodo.org'];

    public static function isAllowedUrl(?string $url): bool
    {
        return is_string($url)
            && 'https' === parse_url($url, PHP_URL_SCHEME)
            && in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), self::HOSTS, true)
            && null === parse_url($url, PHP_URL_PORT)
            && null === parse_url($url, PHP_URL_USER);
    }

    public function deposit(object $target, object $deposit, array $files, array $metadata, callable $remember): array
    {
        $base = rtrim((string) $target->base_url, '/');
        $token = $this->token($target, 'Deposit refused.');

        if (!empty($deposit->external_id)) {
            $record = $this->ok($this->call($token, 'GET', $base.'/api/deposit/depositions/'.rawurlencode($deposit->external_id)), 'read the deposit');
            if (!empty($record['submitted'])) {
                return $this->result($record);
            }
        } else {
            $record = $this->ok($this->call($token, 'POST', $base.'/api/deposit/depositions', '{}'), 'create the deposit');
            $remember((string) $record['id']);
        }

        $id = rawurlencode((string) ($record['id'] ?? ''));
        $bucket = (string) ($record['links']['bucket'] ?? '');
        if ('' === $id || !self::isAllowedUrl($bucket) || parse_url($bucket, PHP_URL_HOST) !== parse_url($base, PHP_URL_HOST)) {
            throw new ReleaseException('Deposit failed.', ['Zenodo returned an unexpected upload location.']);
        }

        foreach ([$files['base_name'].'.zip' => $files['package'], 'release-manifest.json' => $files['manifest'], 'CHANGELOG.md' => $files['changelog']] as $name => $path) {
            $this->ok($this->call($token, 'PUT', rtrim($bucket, '/').'/'.rawurlencode($name), null, $path, 7200), 'upload '.$name);
        }
        $this->ok($this->call($token, 'PUT', $base.'/api/deposit/depositions/'.$id, json_encode(['metadata' => $this->metadata($target, $metadata)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 'set the metadata');

        return $this->result($this->ok($this->call($token, 'POST', $base.'/api/deposit/depositions/'.$id.'/actions/publish', null, null, 300), 'publish the deposit'));
    }

    public function discard(object $target, object $deposit): void
    {
        if (empty($deposit->external_id)) {
            return;
        }
        $base = rtrim((string) $target->base_url, '/');
        $token = $this->token($target, 'Abandon refused.');
        $url = $base.'/api/deposit/depositions/'.rawurlencode((string) $deposit->external_id);

        $read = $this->call($token, 'GET', $url);
        if (404 === $read['status']) {
            return;
        }
        $record = $this->ok($read, 'read the deposit');
        if (!array_key_exists('submitted', $record) || false !== $record['submitted']) {
            throw new ReleaseException('Abandon refused.', ['This deposit is already published at Zenodo, or its state is unclear, so the version cannot be abandoned.']);
        }
        $deleted = $this->call($token, 'DELETE', $url);
        if (($deleted['status'] < 200 || $deleted['status'] >= 300) && 404 !== $deleted['status']) {
            throw new ReleaseException('Abandon refused.', ['Zenodo refused to delete the draft deposit (HTTP '.$deleted['status'].').']);
        }
    }

    private function token(object $target, string $refusal): string
    {
        if (!self::isAllowedUrl(rtrim((string) $target->base_url, '/')) || empty($target->api_token)) {
            throw new ReleaseException($refusal, ['The Zenodo target has no allowed Zenodo address or no API token.']);
        }
        try {
            return \AtomFramework\Core\Security\EncryptionService::decrypt((string) $target->api_token);
        } catch (\Throwable $e) {
            throw new ReleaseException($refusal, ['The Zenodo API token cannot be read with this site\'s encryption key. Enter it again.']);
        }
    }

    /** @return array{status:int, body:array} */
    private function call(string $token, string $method, string $url, ?string $json = null, ?string $file = null, int $timeout = 60): array
    {
        $ch = curl_init($url);
        $headers = ['Authorization: Bearer '.$token, 'Accept: application/json'];
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS];
        $fh = null;
        if (null !== $file) {
            $fh = fopen($file, 'rb');
            $headers[] = 'Content-Type: application/octet-stream';
            $opts[CURLOPT_UPLOAD] = true;
            $opts[CURLOPT_INFILE] = $fh;
            $opts[CURLOPT_INFILESIZE] = filesize($file);
        } elseif (null !== $json) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = $json;
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = false === $body ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($fh) {
            fclose($fh);
        }

        return ['status' => $status, 'body' => (array) json_decode((string) $body, true)];
    }

    private function metadata(object $target, array $m): array
    {
        $related = [['relation' => 'isVersionOf', 'identifier' => $m['concept_doi'], 'scheme' => 'doi']];
        if (!empty($m['previous_doi'])) {
            $related[] = ['relation' => 'isNewVersionOf', 'identifier' => $m['previous_doi'], 'scheme' => 'doi'];
        }
        $out = [
            'upload_type' => 'dataset',
            'title' => $m['title'],
            'creators' => [['name' => $m['creator']]],
            'description' => htmlspecialchars((string) $m['description'], ENT_QUOTES, 'UTF-8'),
            'version' => $m['version'],
            'publication_date' => $m['date'],
            'access_right' => 'open',
            'license' => $m['license'],
            'doi' => $m['doi'],
            'related_identifiers' => $related,
        ];
        if (!empty($target->community)) {
            $out['communities'] = [['identifier' => $target->community]];
        }

        return $out;
    }

    private function ok(array $response, string $step): array
    {
        if ($response['status'] < 200 || $response['status'] >= 300) {
            // Status only: a response body is third-party text and may echo the request.
            throw new ReleaseException('Deposit failed.', ['Zenodo refused to '.$step.' (HTTP '.$response['status'].').']);
        }

        return $response['body'];
    }

    private function result(array $record): array
    {
        return ['external_id' => (string) ($record['id'] ?? ''), 'external_url' => $record['links']['record_html'] ?? ($record['links']['html'] ?? null)];
    }
}
