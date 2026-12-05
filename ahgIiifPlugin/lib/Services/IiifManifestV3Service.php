<?php
declare(strict_types=1);

namespace AhgIiif\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * IIIF Presentation API 3.0 manifest generator.
 *
 * @see https://iiif.io/api/presentation/3.0/
 * @author Johan Pieterse - The Archive and Heritage Group
 */
class IiifManifestV3Service
{
    private string $baseUrl;
    private string $cantaloupeBaseUrl;

    /** Record the current manifest describes - see annotationsFor(). */
    private ?int $annotationObjectId = null;

    public function __construct(?string $baseUrl = null, ?string $cantaloupeBaseUrl = null)
    {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $this->baseUrl = $baseUrl ?? "{$protocol}://{$host}";
        $this->cantaloupeBaseUrl = $cantaloupeBaseUrl ?? \sfConfig::get('app_iiif_cantaloupe_internal_url', 'http://127.0.0.1:8182');
    }

    /**
     * Generate a IIIF Presentation API 3.0 manifest for an object.
     *
     * @param array $object Associative array with keys: id, identifier, title, slug
     * @param array $digitalObjects Array of digital object rows
     * @param string $culture Current culture code
     * @param int|null $cachedPageCount Cached TIFF page count (skip probing if available)
     * @return array The v3 manifest as an associative array
     */
    public function generateV3Manifest(array $object, array $digitalObjects, string $culture = 'en', ?int $cachedPageCount = null): array
    {
        // Carried on the service because buildCanvas() is given a canvas index and
        // image identifiers, not the record. Every canvas of one manifest belongs
        // to the same record, so this is set once per manifest.
        $this->annotationObjectId = ((int) ($object['id'] ?? 0)) ?: null;

        // Build multi-language labels from all available i18n rows
        $multiLangLabels = $this->getMultiLanguageLabels((int) ($object['id'] ?? 0));
        $label = !empty($multiLangLabels)
            ? $multiLangLabels
            : [$culture => [$object['title'] ?: $object['identifier'] ?: 'Untitled']];
        $manifestId = "{$this->baseUrl}/iiif/v3/manifest/{$object['slug']}";

        $items = [];
        $canvasIndex = 1;

        // Which canvases came from which file, so the manifest can carry a table
        // of contents. See buildStructures().
        $canvasGroups = [];

        foreach ($digitalObjects as $do) {
            $imagePath = ltrim($do['path'], '/');
            $cantaloupeId = str_replace('/', '_SL_', $imagePath) . $do['name'];

            $mimeType = strtolower($do['mime_type'] ?? '');
            $fileName = strtolower($do['name'] ?? '');

            // Multi-page TIFF handling
            if ($mimeType === 'image/tiff' || preg_match('/\.tiff?$/i', $fileName)) {
                $pageCount = $cachedPageCount ?? $this->probePageCount($cantaloupeId);

                if ($pageCount > 1) {
                    for ($pageNum = 1; $pageNum <= $pageCount; $pageNum++) {
                        $pageCantaloupeId = "{$cantaloupeId};{$pageNum}";
                        $dims = $this->getImageDimensions($pageCantaloupeId);
                        $items[] = $this->buildCanvas(
                            $manifestId,
                            $canvasIndex,
                            ($do['name'] ?: 'Image') . " - Page {$pageNum}",
                            $pageCantaloupeId,
                            $dims['width'],
                            $dims['height']
                        );
                        $canvasGroups[$do['name'] ?: 'Item'][] = "{$manifestId}/canvas/{$canvasIndex}";
                        $canvasIndex++;
                    }
                    continue;
                }
            }

            // Single image / other types
            $dims = $this->getImageDimensions($cantaloupeId);
            $items[] = $this->buildCanvas(
                $manifestId,
                $canvasIndex,
                $do['name'] ?: "Image {$canvasIndex}",
                $cantaloupeId,
                $dims['width'],
                $dims['height'],
                self::masterSize($do)
            );
            $canvasGroups[$do['name'] ?: "Image {$canvasIndex}"][] = "{$manifestId}/canvas/{$canvasIndex}";
            $canvasIndex++;
        }

        $manifest = [
            '@context' => 'http://iiif.io/api/presentation/3/context.json',
            'id' => $manifestId,
            'type' => 'Manifest',
            'label' => $label,
            'metadata' => [],
            'items' => $items,
        ];

        // Ranges, so a reader gets a table of contents rather than a flat strip of
        // images. See buildStructures().
        $structures = $this->buildStructures($manifestId, $canvasGroups, $culture);
        if ($structures) {
            $manifest['structures'] = $structures;
        }

        if (count($items) > 1) {
            // Where to open. Without it a client picks, and clients disagree.
            $manifest['start'] = [
                'id' => "{$manifestId}/canvas/1",
                'type' => 'Canvas',
            ];

            // How to display it. A multi-page file is a book and should be paged;
            // a set of separate photographs is not, and paging it puts unrelated
            // images side by side as though they were a spread.
            $manifest['behavior'] = $structures ? ['paged'] : ['individuals'];
        }

        // Right-to-left material. Arabic and Hebrew documents are read the other
        // way, and a viewer has no way to know that from the images.
        if ($direction = $this->resolveViewingDirection((int) ($object['id'] ?? 0))) {
            $manifest['viewingDirection'] = $direction;
        }

        // The date timeline browsers sort on - the creation date, not the date the
        // record was catalogued.
        if ($navDate = $this->resolveNavDate((int) ($object['id'] ?? 0))) {
            $manifest['navDate'] = $navDate;
        }

        // The parent description, so a client can walk up out of a single item.
        if ($partOf = $this->resolvePartOf((int) ($object['id'] ?? 0), $culture)) {
            $manifest['partOf'] = [$partOf];
        }

        // rendering - the file itself, as an alternative to viewing it.
        //
        // A manifest describes how to LOOK at something; rendering is how to take
        // it away. A reader who wants the PDF rather than a canvas has no route
        // through the Presentation API without it.
        //
        // Safe by construction: the caller has already run applyMasterAccess(), so
        // $digitalObjects holds whatever representation this requester is entitled
        // to - the master, or the reference derivative in its place. The download
        // route enforces that again on its own account, so an expired session gets
        // 403 rather than a file.
        $rendering = [];

        foreach ($digitalObjects as $do) {
            if (empty($do['id'])) {
                continue;
            }

            $rendering[] = [
                'id' => "{$this->baseUrl}/index.php/media/download/{$do['id']}",
                'type' => $this->renderingType((string) ($do['mime_type'] ?? '')),
                'label' => [$culture => [(string) ($do['name'] ?: 'Download')]],
                'format' => (string) ($do['mime_type'] ?: 'application/octet-stream'),
            ];
        }

        if ($rendering) {
            $manifest['rendering'] = $rendering;
        }

        if ($object['identifier']) {
            $manifest['metadata'][] = [
                'label' => [$culture => ['Identifier']],
                'value' => [$culture => [$object['identifier']]],
            ];
        }

        // Multi-language summary/scope from i18n
        $multiLangSummary = $this->getMultiLanguageField((int) ($object['id'] ?? 0), 'scope_and_content');
        if (!empty($multiLangSummary)) {
            $manifest['summary'] = $multiLangSummary;
        }

        // Rights (#184): Pull from rights table → map to URI
        $rightsUri = $this->resolveRightsUri($object['id'] ?? 0, $culture);
        if ($rightsUri) {
            $manifest['rights'] = $rightsUri;
        }

        // Required statement (#184): Institution attribution (multi-language)
        // Now enriched with IPTC/XMP creator/copyright from first image digital object
        $attribution = $this->resolveRequiredStatement((int) ($object['id'] ?? 0), $culture);
        if ($attribution) {
            $manifest['requiredStatement'] = [
                'label' => ['none' => ['Attribution']],
                'value' => [$culture => [$attribution]],
            ];
        }

        // Provider (#184): Institution details
        $provider = $this->resolveProvider((int) ($object['id'] ?? 0), $culture);
        if ($provider) {
            $manifest['provider'] = [$provider];
        }

        // seeAlso (#184): Link back to the AtoM description page
        if (!empty($object['slug'])) {
            $manifest['seeAlso'] = [[
                'id' => "{$this->baseUrl}/{$object['slug']}",
                'type' => 'Dataset',
                'label' => [$culture => ['Archival description']],
                'format' => 'text/html',
            ]];
        }

        // Thumbnail with dimensions (#184)
        if (!empty($items)) {
            $firstCanvas = $items[0];
            $firstAnno = $firstCanvas['items'][0]['items'][0] ?? null;
            if ($firstAnno) {
                $thumbnailId = str_replace('/full/max/', '/full/200,/', $firstAnno['body']['id']);
                $serviceId = $firstAnno['body']['service'][0]['id'] ?? '';
                $manifest['thumbnail'] = [[
                    'id' => $thumbnailId,
                    'type' => 'Image',
                    'format' => 'image/jpeg',
                    'width' => 200,
                    'height' => (int) round(200 * ($firstCanvas['height'] / max($firstCanvas['width'], 1))),
                    'service' => [
                        [
                            'id' => $serviceId,
                            'type' => 'ImageService2',
                            'profile' => 'level2',
                        ],
                        [
                            'id' => $serviceId,
                            'type' => 'ImageService3',
                            'profile' => 'level2',
                        ],
                    ],
                ]];
            }
        }

        // Auth 2.0 service injection
        $authService = $this->resolveAuthService((int) ($object['id'] ?? 0));
        if ($authService) {
            // Add auth context
            $manifest['@context'] = [
                'http://iiif.io/api/presentation/3/context.json',
                'http://iiif.io/api/auth/2/context.json',
            ];
            $manifest['service'] = [$authService];
        }

        // Content Search 2.0 service block — Mirador needs this to offer a search box
        $this->appendSearchService($manifest, $object['slug'] ?? '');

        // ====================================================================
        // Enrich manifest metadata from IPTC/XMP embedded metadata (#91)
        // ====================================================================
        $this->enrichManifestWithEmbeddedMetadata($manifest, $digitalObjects, $culture);

        return $manifest;
    }

    /**
     * Enrich the manifest "metadata" array and "requiredStatement" with
     * IPTC/XMP fields (creator, copyright, keywords, location) extracted
     * from the first image-type digital object via ahgUniversalMetadataExtractor.
     *
     * @param array &$manifest Manifest array passed by reference
     * @param array $digitalObjects Digital object rows associated with this manifest
     * @param string $culture Current culture code
     * @return void
     */
    private function enrichManifestWithEmbeddedMetadata(array &$manifest, array $digitalObjects, string $culture): void
    {
        $extractorPath = null;
        foreach ([\sfConfig::get('sf_plugins_dir'), dirname(__DIR__, 3) . '/plugins'] as $pluginsDir) {
            $candidate = $pluginsDir . '/ahgMetadataExtractionPlugin/lib/Services/ahgUniversalMetadataExtractor.php';
            if (file_exists($candidate)) {
                $extractorPath = $candidate;
                break;
            }
        }

        $extractorClass = '\ahgUniversalMetadataExtractor';
        if ($extractorPath && !class_exists($extractorClass)) {
            require_once $extractorPath;
        }

        $webDir = class_exists('\sfConfig')
            ? \sfConfig::get('sf_web_dir')
            : (\defined('SF_WEB_DIR') ? SF_WEB_DIR : dirname(__DIR__, 5) . '/web');

        $consolidated = null;
        $gpsData = null;
        $rawDoId = null;

        foreach ($digitalObjects as $do) {
            $mimeType = strtolower($do['mime_type'] ?? '');
            if (strpos($mimeType, 'image/') !== 0) {
                continue;
            }

            $masterUrl = $do['path'] ? '/uploads/' . ltrim($do['path'], '/') : null;
            if (!$masterUrl) {
                continue;
            }

            $filePath = $webDir . '/' . ltrim(parse_url($masterUrl, PHP_URL_PATH), '/');
            if (!file_exists($filePath)) {
                continue;
            }

            // #113: remember the master DO for the stored full-set enrichment below.
            $rawDoId = $do['id'] ?? null;

            if (!class_exists($extractorClass)) {
                break;
            }

            try {
                $extractor = new $extractorClass($filePath, $mimeType);
                $metadata = $extractor->extractAll();
                $consolidated = $metadata['consolidated'] ?? null;
                $gpsData = $metadata['gps'] ?? null;
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal; continue silently
            }
            break; // Use first valid image object
        }

        // #113: expose the COMPLETE stored ExifTool tag set in the manifest,
        // one entry per ExifTool group, GPS-gated (public IIIF surface). Runs
        // independently of the live curated extraction above.
        $this->enrichManifestWithFullEmbeddedMetadata($manifest, $rawDoId, $culture);

        if (!$consolidated) {
            return;
        }

        // Enrich metadata entries
        if (!empty($consolidated['creators'])) {
            foreach ((array)$consolidated['creators'] as $creator) {
                $manifest['metadata'][] = [
                    'label' => [$culture => ['Creator']],
                    'value' => [$culture => [$creator]],
                ];
            }
        }

        if (!empty($consolidated['copyright'])) {
            $manifest['metadata'][] = [
                'label' => [$culture => ['Copyright']],
                'value' => [$culture => [$consolidated['copyright']]],
            ];
        }

        if (!empty($consolidated['keywords'])) {
            $keywords = array_slice((array)$consolidated['keywords'], 0, 20);
            $manifest['metadata'][] = [
                'label' => [$culture => ['Keywords']],
                'value' => [$culture => $keywords],
            ];
        }

        if (!empty($consolidated['location'])) {
            $loc = $consolidated['location'];
            $locParts = array_filter([
                $loc['city'] ?? null,
                $loc['state'] ?? null,
                $loc['country'] ?? null,
            ]);
            if (!empty($locParts)) {
                $manifest['metadata'][] = [
                    'label' => [$culture => ['Location']],
                    'value' => [$culture => [implode(', ', $locParts)]],
                ];
            }
        }

        if (!empty($consolidated['date_created'])) {
            $manifest['metadata'][] = [
                'label' => [$culture => ['Date Created']],
                'value' => [$culture => [$consolidated['date_created']]],
            ];
        }

        if (!empty($consolidated['camera'])) {
            $cam = $consolidated['camera'];
            $cameraStr = trim(($cam['make'] ?? '') . ' ' . ($cam['model'] ?? ''));
            if ($cameraStr) {
                $manifest['metadata'][] = [
                    'label' => [$culture => ['Camera']],
                    'value' => [$culture => [$cameraStr]],
                ];
            }
        }

        if (!empty($gpsData)) {
            $coords = sprintf('%.6f, %.6f', $gpsData['latitude'] ?? 0, $gpsData['longitude'] ?? 0);
            $manifest['metadata'][] = [
                'label' => [$culture => ['GPS Coordinates']],
                'value' => [$culture => [$coords]],
            ];
        }

        // Enrich requiredStatement with IPTC/XMP creator and copyright
        // as supplemental contribution when institution attribution exists
        $creator = !empty($consolidated['creators']) ? implode('; ', (array)$consolidated['creators']) : null;
        $copyright = $consolidated['copyright'] ?? null;

        if ($creator || $copyright) {
            $contributionParts = array_filter([$creator, $copyright]);
            if (!empty($contributionParts)) {
                $contribution = implode(' — ', $contributionParts);

                // Append to existing requiredStatement value, or create one
                if (isset($manifest['requiredStatement']['value'][$culture])) {
                    $existing = $manifest['requiredStatement']['value'][$culture];
                    $manifest['requiredStatement']['value'][$culture] = array_merge($existing, [$contribution]);
                } else {
                    $manifest['requiredStatement'] = [
                        'label' => ['none' => ['Attribution']],
                        'value' => [$culture => [$contribution]],
                    ];
                }
            }
        }
    }

    /**
     * #113: append the complete stored ExifTool tag set to the manifest metadata,
     * one entry per ExifTool group (value = "Tag: value" lines), GPS-gated for
     * the public IIIF surface. No-op if nothing is stored for the DO.
     *
     * @param array    &$manifest Manifest array (by reference)
     * @param int|null $digitalObjectId Master DO id
     * @param string   $culture
     */
    private function enrichManifestWithFullEmbeddedMetadata(array &$manifest, ?int $digitalObjectId, string $culture): void
    {
        if (empty($digitalObjectId)) {
            return;
        }

        $class = '\AtomExtensions\Extensions\MetadataExtraction\Services\EmbeddedMetadataService';
        $path = \sfConfig::get('sf_plugins_dir') . '/ahgMetadataExtractionPlugin/lib/Services/EmbeddedMetadataService.php';
        if (!class_exists($class) && file_exists($path)) {
            require_once $path;
        }
        if (!class_exists($class)) {
            return;
        }

        $svc = new $class();
        $raw = $svc->getRaw((int) $digitalObjectId);
        if (!is_array($raw) || empty($raw)) {
            return;
        }

        if (!isset($manifest['metadata']) || !is_array($manifest['metadata'])) {
            $manifest['metadata'] = [];
        }

        $grouped = $svc->gpsGate($svc->group($raw));
        foreach ($grouped as $group => $tags) {
            $lines = [];
            foreach ((array) $tags as $tag => $value) {
                $lines[] = $tag . ': ' . (is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (string) $value);
            }
            if (!empty($lines)) {
                $manifest['metadata'][] = [
                    'label' => [$culture => ['Embedded · ' . $group]],
                    'value' => [$culture => $lines],
                ];
            }
        }
    }

    /**
     * Attach the IIIF Content Search 2.0 service block (and its nested
     * AutoCompleteService2) to the manifest in-place.
     *
     * Pres 3 format: id + type. Pres 2 compat: @id + @type also included.
     * Ref: https://iiif.io/api/search/2.0/
     *
     * @param array<string,mixed> $manifest passed by reference
     * @param string $slug Object slug used to build the search/autoload URLs
     */
    private function appendSearchService(array &$manifest, string $slug): void
    {
        if (empty($slug)) {
            return;
        }

        $baseUrl = $this->baseUrl;
        $manifestRoot = "{$baseUrl}/iiif/v3/manifest/{$slug}";
        $searchUrl = "{$manifestRoot}/search";
        $autoUrl = "{$manifestRoot}/autocomplete";

        $searchService = [
            '@id' => $searchUrl,
            'id' => $searchUrl,
            '@type' => 'SearchService2',
            'type' => 'SearchService2',
            'profile' => 'http://iiif.io/api/search/2/search',
            'service' => [
                [
                    '@id' => $autoUrl,
                    'id' => $autoUrl,
                    '@type' => 'AutoCompleteService2',
                    'type' => 'AutoCompleteService2',
                    'profile' => 'http://iiif.io/api/search/2/autocomplete',
                ],
            ],
        ];

        if (!isset($manifest['service']) || !is_array($manifest['service'])) {
            $manifest['service'] = [];
        }
        $manifest['service'][] = $searchService;
    }

    /**
     * Resolve Auth 2.0 service description for this object (if protected).
     */
    private function resolveAuthService(int $objectId): ?array
    {
        if (!$objectId) {
            return null;
        }

        try {
            require_once dirname(__DIR__) . '/Services/IiifAuthService.php';
            $auth = new \IiifAuthService($this->baseUrl);
            $service = $auth->getAuth2ServiceForObject($objectId);

            if (!$service) {
                return null;
            }

            return $auth->formatServiceDescriptionV2($service);
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Auth lookup failure is non-fatal
            return null;
        }
    }

    /**
     * Is a IIIF image server actually reachable?
     *
     * Setting app_iiif_image_server: 'on' | 'off' | 'auto' (default). 'auto' probes
     * once per request and caches - cheap, and it means an install that later gains
     * an image server starts serving full manifests without a config change.
     */
    public function imageServerAvailable(): bool
    {
        static $available = null;

        if (null !== $available) {
            return $available;
        }

        $mode = (string) \sfConfig::get('app_iiif_image_server', 'auto');
        if ('off' === $mode) {
            return $available = false;
        }
        if ('on' === $mode) {
            return $available = true;
        }

        $ch = curl_init(rtrim($this->cantaloupeBaseUrl, '/') . '/iiif/2');
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 1,
            CURLOPT_CONNECTTIMEOUT => 1,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Any HTTP answer means something is listening; a connection failure gives 0.
        return $available = ($code > 0 && $code < 500);
    }

    /**
     * Canvas for installs with no image server: the derivative is painted directly
     * and no ImageService is advertised.
     */
    private function buildCanvasWithoutImageService(string $canvasId, string $label, string $cantaloupeId, int $width, int $height): array
    {
        // The id encodes the web path with '/' replaced by '_SL_'; reverse it.
        $path = '/' . ltrim(str_replace('_SL_', '/', $cantaloupeId), '/');

        // With no image service the viewer lays the canvas out from these numbers, so
        // a wrong width/height visibly distorts the image. The caller's values come
        // from digital_object, which is often empty for derivatives, so measure the
        // file we are actually painting.
        $file = rtrim((string) \sfConfig::get('sf_web_dir'), '/') . $path;
        if (is_readable($file) && ($size = @getimagesize($file))) {
            $width = (int) $size[0];
            $height = (int) $size[1];
        }

        return $this->withoutEmptyAnnotations([
            'id' => $canvasId,
            'type' => 'Canvas',
            'label' => ['none' => [$label]],
            'width' => $width,
            'height' => $height,
            // Same on the no-image-service path. An instance without an image
            // server still has annotations, and omitting this here would make the
            // feature appear to work only where Cantaloupe happens to be running.
            'annotations' => $this->annotationsFor($canvasId),
            'items' => [[
                'id' => "{$canvasId}/page",
                'type' => 'AnnotationPage',
                'items' => [[
                    'id' => "{$canvasId}/page/annotation",
                    'type' => 'Annotation',
                    'motivation' => 'painting',
                    'body' => [
                        'id' => $this->baseUrl . $path,
                        'type' => 'Image',
                        'format' => 'image/jpeg',
                        'width' => $width,
                        'height' => $height,
                    ],
                    'target' => $canvasId,
                ]],
            ]],
        ]);
    }

    /**
     * Build a v3 canvas with annotation page and painting annotation.
     */
    /**
     * The Presentation 3 class for a rendering, from its media type.
     *
     * Not cosmetic: a client decides what to do with a rendering from its type,
     * and calling a PDF an Image is how one gets opened in the wrong viewer.
     */
    private function renderingType(string $mimeType): string
    {
        if (0 === strpos($mimeType, 'image/')) {
            return 'Image';
        }

        if (0 === strpos($mimeType, 'video/')) {
            return 'Video';
        }

        if (0 === strpos($mimeType, 'audio/')) {
            return 'Sound';
        }

        if (0 === strpos($mimeType, 'text/') || 'application/pdf' === $mimeType) {
            return 'Text';
        }

        return 'Dataset';
    }

    /**
     * Reading direction, from the description's own language.
     *
     * IIIF names four; only right-to-left is worth deriving, because a viewer
     * defaults to left-to-right and gets Arabic, Hebrew, Persian and Urdu
     * backwards with no indication anything is wrong.
     */
    private function resolveViewingDirection(int $objectId): ?string
    {
        if (!$objectId) {
            return null;
        }

        try {
            // AtoM keeps the language of the material in the property table as a
            // serialised array, NOT on information_object_i18n - which has no
            // language column at all. Worth stating, because the obvious guess is
            // wrong and the catch below would have hidden it permanently: the
            // query fails, null comes back, and a manifest that never carries a
            // direction looks exactly like material that is all left-to-right.
            $raw = (string) DB::table('property as p')
                ->join('property_i18n as pi', 'pi.id', '=', 'p.id')
                ->where('p.object_id', $objectId)
                ->where('p.name', 'language')
                ->value('pi.value');

            if ('' === $raw) {
                return null;
            }

            $languages = @unserialize($raw);
            $languages = is_array($languages) ? $languages : [$raw];

            foreach ($languages as $lang) {
                if (in_array(strtolower(substr((string) $lang, 0, 2)), ['ar', 'he', 'fa', 'ur'], true)) {
                    return 'right-to-left';
                }
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // A manifest without a direction is fine; one that throws is not.
        }

        return null;
    }

    /**
     * navDate, the date a timeline browser sorts on.
     *
     * Deliberately the creation date rather than any date on the record: a
     * timeline of when things were catalogued is of no interest to anyone.
     * Ranges collapse to their start date, which is what a point on a timeline
     * has to be.
     */
    private function resolveNavDate(int $objectId): ?string
    {
        if (!$objectId) {
            return null;
        }

        try {
            $date = DB::table('event')
                ->where('object_id', $objectId)
                ->whereNotNull('start_date')
                ->orderBy('start_date')
                ->value('start_date');

            if (!$date) {
                return null;
            }

            // "1950-00-00" (unknown month and day) became 1949-11-30 through strtotime.
            $iso = \AtomExtensions\Helpers\DateHelper::toIsoDate(preg_replace('/(-00)+$/', '', (string) $date));

            return $iso ? $iso.'T00:00:00Z' : null;
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return null;
        }
    }

    /**
     * The parent description, as a Collection reference.
     *
     * Lets a client walk up from an item to the series it belongs to. Skipped at
     * the top of the tree, and skipped for AtoM's synthetic root - which is a row
     * rather than a description and has no manifest of its own.
     */
    private function resolvePartOf(int $objectId, string $culture): ?array
    {
        if (!$objectId) {
            return null;
        }

        try {
            $parentId = (int) DB::table('information_object')
                ->where('id', $objectId)
                ->value('parent_id');

            // 1 is QubitInformationObject::ROOT_ID.
            if (!$parentId || 1 === $parentId) {
                return null;
            }

            $slug = DB::table('slug')->where('object_id', $parentId)->value('slug');

            if (!$slug) {
                return null;
            }

            $title = DB::table('information_object_i18n')
                ->where('id', $parentId)
                ->orderByRaw("culture = ? DESC", [$culture])
                ->value('title');

            return [
                'id' => "{$this->baseUrl}/iiif/v3/manifest/{$slug}",
                'type' => 'Collection',
                'label' => [$culture => [(string) ($title ?: $slug)]],
            ];
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return null;
        }
    }

    /**
     * Ranges for the manifest, one per file.
     *
     * Without structures a IIIF client shows a flat strip of images: a
     * twelve-page letter and the envelope beside it are indistinguishable, and
     * there is no way to jump to a section. Ranges are what viewers turn into a
     * table of contents, and their absence is the most visible difference
     * between our manifests and a well-formed one from a national library.
     *
     * The grouping is by digital object rather than by descriptive hierarchy,
     * because a manifest covers one description: its canvases are that record's
     * files, and a multi-page TIFF expands into a canvas per page. So the useful
     * structure is "this file, these pages".
     *
     * Emitted only when it says something. One file with one page needs no table
     * of contents, and a range per canvas where every range holds exactly one
     * canvas is noise that some viewers render as an empty sidebar.
     *
     * @param array $groups label => [canvas id, ...] in canvas order
     */
    private function buildStructures(string $manifestId, array $groups, string $culture): array
    {
        $groups = array_filter($groups);

        if (!$groups) {
            return [];
        }

        $canvasCount = array_sum(array_map('count', $groups));

        // Nothing to navigate.
        if ($canvasCount < 2) {
            return [];
        }

        // Several files, each a single image: the canvas labels already say
        // everything a range would, so ranges add a level and no information.
        if (count($groups) === $canvasCount) {
            return [];
        }

        $structures = [];
        $index = 1;

        foreach ($groups as $label => $canvasIds) {
            $structures[] = [
                'id' => "{$manifestId}/range/{$index}",
                'type' => 'Range',
                'label' => [$culture => [(string) $label]],
                'items' => array_map(
                    static fn ($id) => ['id' => $id, 'type' => 'Canvas'],
                    $canvasIds
                ),
            ];
            ++$index;
        }

        return $structures;
    }

    /**
     * The non-painting annotations attached to a canvas.
     *
     * A canvas advertises annotations that are ABOUT the image through an
     * `annotations` property; `items` is the painting annotation, which is the
     * image itself. Without this property a viewer is never told the
     * AnnotationPage exists, never fetches it, and shows nothing - which is why
     * /iiif/annotations/object/:id has served a valid W3C AnnotationPage for as
     * long as it has existed while no viewer anywhere displayed one. See #294.
     *
     * WHAT THIS DOES NOT DECIDE
     *
     * There are several annotation stores in the suite and which one is
     * authoritative is still open. This points at the serving ENDPOINT, not at a
     * table, so that question stays open: whatever the endpoint is later made to
     * read, every manifest already published keeps working and needs no reissue.
     *
     * Returned as a referenced AnnotationPage - id and type only, no items - so a
     * viewer fetches it on demand rather than every manifest carrying every
     * annotation inline.
     */
    private function annotationsFor(string $canvasId): array
    {
        if (null === $this->annotationObjectId) {
            return [];
        }

        return [[
            'id' => "{$this->baseUrl}/iiif/annotations/object/{$this->annotationObjectId}",
            'type' => 'AnnotationPage',
        ]];
    }

    /**
     * Drop an empty annotations key rather than publishing "annotations": [].
     *
     * An empty array is legal and says nothing; a canvas with no annotations
     * should simply not carry the property.
     */
    private function withoutEmptyAnnotations(array $canvas): array
    {
        if (empty($canvas['annotations'])) {
            unset($canvas['annotations']);
        }

        return $canvas;
    }

    /**
     * The master's pixel size when a reference copy stands in for it (visitors),
     * read from the file's header only; null otherwise. Every viewer then gets the
     * same canvas, so a shared view (content state, canvas coordinates) means the
     * same area whichever copy is painted on it.
     */
    public static function masterSize(array $do): ?array
    {
        if (empty($do['master_path']) || empty($do['master_name'])) {
            return null;
        }
        $file = rtrim((string) \sfConfig::get('sf_web_dir'), '/').'/'.trim($do['master_path'], '/').'/'.$do['master_name'];
        $size = is_file($file) ? @getimagesize($file) : false;

        return $size && $size[0] > 0 && $size[1] > 0 ? ['width' => (int) $size[0], 'height' => (int) $size[1]] : null;
    }

    private function buildCanvas(string $manifestId, int $index, string $label, string $cantaloupeId, int $width, int $height, ?array $canvasSize = null): array
    {
        $canvasId = "{$manifestId}/canvas/{$index}";
        $imageApiBase = "{$this->baseUrl}/iiif/2/{$cantaloupeId}";

        // Without an image server the /iiif/2/* URLs 404 and return AtoM's HTML error
        // page. A viewer that fetches info.json then dies on "Unexpected token '<'"
        // is worse than one that shows a flat image, so when no image server is
        // available we point the body at the derivative directly and omit the
        // ImageService entirely - a manifest with no service is valid IIIF, and
        // viewers fall back to displaying the image as-is.
        if (!$this->imageServerAvailable()) {
            return $this->buildCanvasWithoutImageService($canvasId, $label, $cantaloupeId, $width, $height);
        }

        return $this->withoutEmptyAnnotations([
            'id' => $canvasId,
            'type' => 'Canvas',
            'label' => ['none' => [$label]],
            'width' => $canvasSize['width'] ?? $width,
            'height' => $canvasSize['height'] ?? $height,
            'annotations' => $this->annotationsFor($canvasId),
            'items' => [
                [
                    'id' => "{$canvasId}/page",
                    'type' => 'AnnotationPage',
                    'items' => [
                        [
                            'id' => "{$canvasId}/page/annotation",
                            'type' => 'Annotation',
                            'motivation' => 'painting',
                            'body' => [
                                'id' => "{$imageApiBase}/full/max/0/default.jpg",
                                'type' => 'Image',
                                'format' => 'image/jpeg',
                                'width' => $width,
                                'height' => $height,
                                'service' => [
                                    [
                                        'id' => $imageApiBase,
                                        'type' => 'ImageService2',
                                        'profile' => 'level2',
                                    ],
                                    [
                                        'id' => $imageApiBase,
                                        'type' => 'ImageService3',
                                        'profile' => 'level2',
                                    ],
                                ],
                            ],
                            'target' => $canvasId,
                        ],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Probe Cantaloupe for multi-page TIFF page count.
     */
    private function probePageCount(string $cantaloupeId): int
    {
        $page2Url = "{$this->cantaloupeBaseUrl}/iiif/2/{$cantaloupeId};2/info.json";
        $page2Info = @file_get_contents($page2Url);

        if ($page2Info === false) {
            return 1;
        }

        $pageCount = 2;
        for ($i = 3; $i <= 100; $i++) {
            $pageUrl = "{$this->cantaloupeBaseUrl}/iiif/2/{$cantaloupeId};{$i}/info.json";
            $ctx = stream_context_create(['http' => ['timeout' => 1]]);
            $pageInfo = @file_get_contents($pageUrl, false, $ctx);
            if ($pageInfo === false) {
                break;
            }
            $pageCount = $i;
        }

        return $pageCount;
    }

    /**
     * Get image dimensions from Cantaloupe info.json.
     */
    private function getImageDimensions(string $cantaloupeId): array
    {
        $infoUrl = "{$this->cantaloupeBaseUrl}/iiif/2/{$cantaloupeId}/info.json";
        $infoJson = @file_get_contents($infoUrl);

        if ($infoJson) {
            $info = json_decode($infoJson, true);
            return [
                'width' => $info['width'] ?? 1000,
                'height' => $info['height'] ?? 1000,
            ];
        }

        return ['width' => 1000, 'height' => 1000];
    }

    /**
     * Resolve rights URI from the rights table for this object.
     * Maps to Creative Commons or RightsStatements.org URIs.
     */
    private function resolveRightsUri(int $objectId, string $culture = 'en'): ?string
    {
        if (!$objectId) {
            return null;
        }

        try {
            // AtoM links rights to objects via the relation table
            $right = DB::table('relation as rel')
                ->join('rights as r', 'r.id', '=', 'rel.object_id')
                ->leftJoin('rights_i18n as ri', function ($join) {
                    $join->on('r.id', '=', 'ri.id')->where('ri.culture', '=', $culture);
                })
                ->where('rel.subject_id', $objectId)
                ->where('rel.type_id', function ($q) {
                    $q->select('id')->from('term')->where('taxonomy_id', 59)->limit(1);
                })
                ->select('r.basis_id', 'ri.license_note', 'ri.rights_note')
                ->first();

            if (!$right) {
                return null;
            }

            // Check for Creative Commons or RightsStatements.org URL
            foreach (['license_note', 'rights_note'] as $field) {
                $text = $right->$field ?? '';
                if (preg_match('#https?://creativecommons\.org/\S+#', $text, $m)) {
                    return $m[0];
                }
                if (preg_match('#https?://rightsstatements\.org/\S+#', $text, $m)) {
                    return $m[0];
                }
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Rights lookup failure is non-fatal
        }

        return null;
    }

    /**
     * Resolve requiredStatement (institution attribution) for the object.
     */
    private function resolveRequiredStatement(int $objectId, string $culture): ?string
    {
        if (!$objectId) {
            return null;
        }

        // Try ahg_settings for IIIF-specific attribution
        try {
            $attribution = DB::table('ahg_settings')
                ->where('setting_key', 'iiif_attribution')
                ->value('setting_value');

            if (!empty($attribution)) {
                return $attribution;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // ahg_settings table may not exist
        }

        // Fall back to repository name
        $repoId = DB::table('information_object')
            ->where('id', $objectId)
            ->value('repository_id');

        if ($repoId) {
            $name = DB::table('actor_i18n')
                ->where('id', $repoId)
                ->where('culture', $culture)
                ->value('authorized_form_of_name');

            if (!empty($name)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Resolve provider (institution) for the manifest.
     */
    private function resolveProvider(int $objectId, string $culture): ?array
    {
        if (!$objectId) {
            return null;
        }

        $repoId = DB::table('information_object')
            ->where('id', $objectId)
            ->value('repository_id');

        if (!$repoId) {
            return null;
        }

        $repo = DB::table('actor_i18n')
            ->where('id', $repoId)
            ->where('culture', $culture)
            ->select('authorized_form_of_name')
            ->first();

        if (!$repo || empty($repo->authorized_form_of_name)) {
            return null;
        }

        $slug = DB::table('slug')
            ->where('object_id', $repoId)
            ->value('slug');

        $provider = [
            'id' => $slug ? "{$this->baseUrl}/{$slug}" : "{$this->baseUrl}",
            'type' => 'Agent',
            'label' => [$culture => [$repo->authorized_form_of_name]],
        ];

        // Add homepage
        $provider['homepage'] = [[
            'id' => $this->baseUrl,
            'type' => 'Text',
            'label' => [$culture => [$repo->authorized_form_of_name]],
            'format' => 'text/html',
        ]];

        return $provider;
    }

    /**
     * Get multi-language labels (title) for an object from all available cultures.
     *
     * @return array<string, string[]> e.g. {"en": ["Title"], "af": ["Titel"]}
     */
    private function getMultiLanguageLabels(int $objectId): array
    {
        if (!$objectId) {
            return [];
        }

        $rows = DB::table('information_object_i18n')
            ->where('id', $objectId)
            ->whereNotNull('title')
            ->where('title', '!=', '')
            ->select('culture', 'title')
            ->get();

        $labels = [];
        foreach ($rows as $row) {
            $labels[$row->culture] = [$row->title];
        }

        return $labels;
    }

    /**
     * Get a multi-language field from information_object_i18n.
     *
     * @return array<string, string[]> Language map
     */
    private function getMultiLanguageField(int $objectId, string $field): array
    {
        if (!$objectId) {
            return [];
        }

        $allowed = ['scope_and_content', 'extent_and_medium', 'archival_history', 'arrangement'];
        if (!in_array($field, $allowed, true)) {
            return [];
        }

        $rows = DB::table('information_object_i18n')
            ->where('id', $objectId)
            ->whereNotNull($field)
            ->where($field, '!=', '')
            ->select('culture', $field)
            ->get();

        $values = [];
        foreach ($rows as $row) {
            $values[$row->culture] = [$row->$field];
        }

        return $values;
    }
}
