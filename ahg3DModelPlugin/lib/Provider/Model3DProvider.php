<?php

declare(strict_types=1);

namespace ahg3DModelPlugin\Provider;

use AtomFramework\Contracts\Model3DProviderInterface;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Model 3D Provider implementation.
 *
 * Adapts the Model3DService to the framework's Model3DProviderInterface.
 * This allows the framework to use 3D model capabilities without hardcoded require_once.
 */
class Model3DProvider implements Model3DProviderInterface
{
    private const SUPPORTED_FORMATS = [
        'model/gltf-binary' => 'glb',
        'model/gltf+json' => 'gltf',
        'model/obj' => 'obj',
        'model/stl' => 'stl',
        'application/x-ply' => 'ply',
        'model/vnd.usdz+zip' => 'usdz',
    ];

    private const FORMAT_EXTENSIONS = ['glb', 'gltf', 'obj', 'stl', 'ply', 'usdz'];

    /**
     * {@inheritdoc}
     */
    public function is3dModel(int $digitalObjectId): bool
    {
        try {
            $digitalObject = DB::table('digital_object')
                ->where('id', $digitalObjectId)
                ->first();

            if (!$digitalObject) {
                return false;
            }

            // Check by MIME type
            if (isset(self::SUPPORTED_FORMATS[$digitalObject->mime_type])) {
                return true;
            }

            // Check by file extension
            $name = $digitalObject->name ?? '';
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            return in_array($extension, self::FORMAT_EXTENSIONS, true);
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getViewerConfig(int $digitalObjectId): array
    {
        $digitalObject = DB::table('digital_object')
            ->where('id', $digitalObjectId)
            ->first();

        if (!$digitalObject) {
            return [];
        }

        $format = self::SUPPORTED_FORMATS[$digitalObject->mime_type] ??
            strtolower(pathinfo($digitalObject->name ?? '', PATHINFO_EXTENSION));

        // Get viewer settings
        $settings = $this->getSettings();

        return [
            'viewer' => $settings['default_viewer'] ?? 'model-viewer',
            'config' => [
                'modelUrl' => '/' . trim($digitalObject->path ?? '', '/') . '/' . $digitalObject->name,
                'format' => $format,
                'mimeType' => $digitalObject->mime_type,
                'name' => $digitalObject->name,
                'size' => $digitalObject->byte_size ?? 0,
                'enableAr' => $settings['enable_ar'] ?? true,
                'enableFullscreen' => $settings['enable_fullscreen'] ?? true,
                'background' => $settings['default_background'] ?? '#f5f5f5',
                'autoRotate' => $settings['enable_auto_rotate'] ?? true,
            ],
            'formats' => self::FORMAT_EXTENSIONS,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedFormats(): array
    {
        return self::FORMAT_EXTENSIONS;
    }

    /**
     * {@inheritdoc}
     */
    public function generateThumbnail(int $digitalObjectId, array $options = []): array
    {
        // Check if model exists
        $digitalObject = DB::table('digital_object')
            ->where('id', $digitalObjectId)
            ->first();

        if (!$digitalObject) {
            return [
                'success' => false,
                'path' => null,
                'error' => 'Digital object not found',
            ];
        }

        // An existing thumbnail derivative is the answer unless a new one is asked for.
        $thumb = $this->thumbnailPath($digitalObjectId);
        if ($thumb && empty($options['force'])) {
            return ['success' => true, 'path' => $thumb, 'error' => null];
        }

        // The framework's renderer (Blender, then the headless browser) makes the
        // reference image and thumbnail derivatives, as `php bin/atom 3d:derivatives` does.
        $service = new \AtomExtensions\Services\ThreeDThumbnailService();
        if (!$service->is3DModel((string) $digitalObject->name)) {
            return ['success' => false, 'path' => null, 'error' => 'Not a 3D model'];
        }
        // createDerivatives() updates existing derivative rows in place, so force needs nothing more.
        if (!$service->createDerivatives($digitalObjectId)) {
            return ['success' => false, 'path' => null, 'error' => 'The 3D renderer made no image; see log/3d-thumbnail.log'];
        }

        $thumb = $this->thumbnailPath($digitalObjectId);

        return $thumb
            ? ['success' => true, 'path' => $thumb, 'error' => null]
            : ['success' => false, 'path' => null, 'error' => 'No thumbnail derivative after rendering'];
    }

    /** Full path of the record's thumbnail derivative, or null. */
    private function thumbnailPath(int $digitalObjectId): ?string
    {
        $row = DB::table('digital_object')
            ->where('parent_id', $digitalObjectId)
            ->where('usage_id', \QubitTerm::THUMBNAIL_ID)
            ->first(['path', 'name']);
        if (!$row) {
            return null;
        }
        $path = rtrim(\sfConfig::get('sf_web_dir', \sfConfig::get('sf_root_dir')), '/').'/'.ltrim((string) $row->path, '/').$row->name;

        return is_file($path) ? $path : null;
    }

    /**
     * Get 3D viewer settings.
     */
    private function getSettings(): array
    {
        try {
            $settings = [];
            $rows = DB::table('viewer_3d_settings')->get();

            foreach ($rows as $row) {
                $value = $row->setting_value;
                if ($row->setting_type === 'boolean') {
                    $value = (bool) $value;
                } elseif ($row->setting_type === 'integer') {
                    $value = (int) $value;
                } elseif ($row->setting_type === 'json') {
                    $value = json_decode($value, true);
                }
                $settings[$row->setting_key] = $value;
            }

            return $settings;
        } catch (\Exception $e) {
            return [
                'default_viewer' => 'model-viewer',
                'enable_ar' => true,
                'enable_fullscreen' => true,
                'default_background' => '#f5f5f5',
                'enable_auto_rotate' => true,
            ];
        }
    }
}
