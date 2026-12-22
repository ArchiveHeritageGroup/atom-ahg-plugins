<?php

namespace AhgPortableExportPlugin\Services\Release;

/**
 * Reads a built Portable Export zip (catalogue#322): SHA-256 of every file, the
 * records it carries and what it says about its own disclosure checks.
 *
 * PSIS package layout: data/catalogue.json (the descriptions), data/manifest.json
 * (one entry per copied file: type, object_id, filename, checksum), files under
 * objects/{master,thumb,ref,pdf}/, data/disclosure-summary.json.
 */
class PackageInspector
{
    /** Tree positions are renumbered by unrelated edits, so they are not a change to a record. */
    private const IGNORED_FIELDS = ['lft', 'rgt'];

    /** data/manifest.json types and the folder each lands in. */
    private const TYPE_DIRS = ['master' => 'objects/master/', 'thumbnail' => 'objects/thumb/', 'reference' => 'objects/ref/', 'pdf' => 'objects/pdf/'];

    /**
     * @return array{files:array, records:array, asset_record_ids:int[], disclosure:?array, problems:string[]}
     */
    public function inspect(string $zipPath): array
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($zipPath, \ZipArchive::RDONLY)) {
            throw new ReleaseException('The package could not be opened.', ['The package is not a readable zip file.']);
        }

        $files = [];
        $problems = [];
        $assetIds = [];
        try {
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $name = (string) $zip->getNameIndex($i);
                if ('/' === substr($name, -1)) {
                    continue;
                }
                if (!$this->isSafeName($name)) {
                    $problems[] = 'The package contains an unsafe path: '.$name;

                    continue;
                }
                $zip->getExternalAttributesIndex($i, $os, $attr);
                if (\ZipArchive::OPSYS_UNIX === $os && 0120000 === (($attr >> 16) & 0170000)) {
                    $problems[] = 'The package contains a symbolic link: '.$name;

                    continue;
                }
                $stream = $zip->getStream($name);
                if (false === $stream) {
                    $problems[] = 'A file in the package could not be read: '.$name;

                    continue;
                }
                $ctx = hash_init('sha256');
                $bytes = hash_update_stream($ctx, $stream);
                fclose($stream);
                $files[$name] = ['path' => $name, 'sha256' => hash_final($ctx), 'bytes' => $bytes];
            }
            // ponytail: decodes catalogue.json whole, as the export builds it whole.
            // Ceiling is memory on very large exports; upgrade path is a streaming parser.
            $catalogue = json_decode((string) $zip->getFromName('data/catalogue.json'), true);
            $disclosure = json_decode((string) $zip->getFromName('data/disclosure-summary.json'), true);
            $assets = $zip->locateName('data/manifest.json') === false ? [] : json_decode((string) $zip->getFromName('data/manifest.json'), true);
        } finally {
            $zip->close();
        }

        $records = [];
        if (!is_array($catalogue)) {
            $problems[] = 'The package has no readable record list (data/catalogue.json).';
        } else {
            foreach ($catalogue as $io) {
                if (!is_array($io) || (int) ($io['id'] ?? 0) <= 0) {
                    $problems[] = 'The record list contains an entry with no valid id.';

                    continue;
                }
                $records[(int) $io['id']] = $this->fingerprint($io);
                // File names are disclosure too, so a listed object counts even when its file was not copied.
                if (!empty($io['digital_objects'])) {
                    $assetIds[(int) $io['id']] = true;
                }
            }
        }

        if (!is_array($assets)) {
            $problems[] = 'The package file list (data/manifest.json) is not readable.';
            $assets = [];
        }
        array_push($problems, ...$this->fixityProblems($assets, $files, $assetIds));

        ksort($files);

        return [
            'files' => array_values($files),
            'records' => $records,
            'asset_record_ids' => array_keys($assetIds),
            'disclosure' => is_array($disclosure) ? $disclosure : null,
            'problems' => $problems,
        ];
    }

    /**
     * Every copied file must be listed in data/manifest.json with a matching
     * SHA-256, and every listed file must be in the package.
     *
     * @return string[]
     */
    private function fixityProblems(array $assets, array $files, array &$assetIds): array
    {
        $problems = [];
        $listed = [];
        foreach ($assets as $a) {
            $dir = self::TYPE_DIRS[$a['type'] ?? ''] ?? null;
            if (!is_array($a) || null === $dir || empty($a['filename']) || (int) ($a['object_id'] ?? 0) <= 0) {
                $problems[] = 'The package file list has an entry it cannot place.';

                continue;
            }
            $path = $dir.$a['filename'];
            $listed[$path] = true;
            $assetIds[(int) $a['object_id']] = true;
            if (($files[$path]['sha256'] ?? null) !== ($a['checksum'] ?? '')) {
                $problems[] = 'Fixity check failed for '.$path;
            }
        }
        $unlisted = [];
        foreach (array_keys($files) as $path) {
            if (0 === strpos($path, 'objects/') && !isset($listed[$path])) {
                $unlisted[] = $path;
            }
        }
        if ([] !== $unlisted) {
            $problems[] = count($unlisted).' file(s) are not covered by the package file list: '.implode(', ', array_slice($unlisted, 0, 5));
        }

        return $problems;
    }

    /**
     * Identifier plus a short hash per field. Values are deliberately not kept:
     * the changelog is public and a corrected value may be the thing that had
     * to be removed.
     */
    private function fingerprint(array $io): array
    {
        $fields = [];
        foreach ($io as $field => $value) {
            if ('id' === $field || in_array($field, self::IGNORED_FIELDS, true) || null === $value || '' === $value || [] === $value) {
                continue;
            }
            $fields[$field] = substr(hash('sha256', json_encode($value, JSON_UNESCAPED_UNICODE)), 0, 16);
        }

        return ['identifier' => isset($io['identifier']) ? (string) $io['identifier'] : null, 'fields' => $fields];
    }

    private function isSafeName(string $name): bool
    {
        return '/' !== substr($name, 0, 1) && false === strpos($name, '\\') && false === strpos($name, "\0")
            && !in_array('..', explode('/', $name), true);
    }
}
