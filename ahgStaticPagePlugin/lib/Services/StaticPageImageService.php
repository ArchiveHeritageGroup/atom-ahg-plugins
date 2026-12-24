<?php

namespace AhgStaticPage\Services;

/**
 * Image uploads for static pages (catalog #317, port of artefactual/atom#2433).
 *
 * Upstream stores static page images in the static directory configured as
 * app.yml "static: path" (default uploads/r/static/conf), the same folder that
 * holds the site logo and favicon. This service keeps that location but, unlike
 * upstream, never keeps the uploaded file name:
 *
 *   - the type is decided by the file's real content (finfo + getimagesize),
 *     never by the name or the browser's Content-Type;
 *   - only PNG, JPEG, GIF and WebP are accepted. SVG is refused, because an
 *     SVG is a script-capable document and there is no sanitiser here;
 *   - the stored name is "sp-" + 32 random hex characters + the extension that
 *     matches the detected type, so a name can never carry a path, a second
 *     extension or anything executable;
 *   - list and delete only ever see names that match that exact pattern, so
 *     the logo, the favicon and anything else in the folder are invisible to
 *     them and path traversal is impossible.
 *
 * The validation and file handling here use no Symfony or database calls, so
 * the offline check in testing/check-image-upload.php can run them directly.
 */
class StaticPageImageService
{
    /** Largest accepted upload, in bytes (5 MiB). */
    public const MAX_BYTES = 5242880;

    /** Largest accepted width or height, in pixels (guards against decompression bombs). */
    public const MAX_DIMENSION = 10000;

    /** Real content type => stored extension. */
    public const ALLOWED = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    /** getimagesize() type => the content type it must agree with. */
    private const IMAGE_TYPES = [
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_GIF => 'image/gif',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    /** Pattern every stored name matches. Nothing else is listed or deleted. */
    public const NAME_PATTERN = '/^sp-[a-f0-9]{32}\.(png|jpg|gif|webp)$/D';

    public const DEFAULT_PATH = 'uploads/r/static/conf';
    public const DEFAULT_ALIAS = '/uploads/r/static/conf';

    /**
     * Check an uploaded file.
     *
     * @param array $file one entry of $_FILES (tmp_name, size, error)
     *
     * @return array ['ok' => bool, 'error' => string|null, 'mime' => string|null, 'ext' => string|null]
     */
    public static function validate(array $file): array
    {
        $fail = function (string $message) {
            return ['ok' => false, 'error' => $message, 'mime' => null, 'ext' => null];
        };

        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if (UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error) {
            return $fail('The image is larger than the server allows.');
        }
        if (UPLOAD_ERR_NO_FILE === $error) {
            return $fail('No file was uploaded.');
        }
        if (UPLOAD_ERR_OK !== $error) {
            return $fail('The upload did not complete.');
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ('' === $tmp || !is_file($tmp)) {
            return $fail('No file was uploaded.');
        }

        // The real size on disk, not the client's claim.
        $size = filesize($tmp);
        if (false === $size || 0 === $size) {
            return $fail('The file is empty.');
        }
        if ($size > self::MAX_BYTES) {
            return $fail(sprintf('The image is larger than %d MB.', self::MAX_BYTES / 1048576));
        }

        // Type from content. finfo and getimagesize must both agree.
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::ALLOWED[$mime])) {
            return $fail('Only PNG, JPEG, GIF and WebP images can be uploaded.');
        }

        $info = @getimagesize($tmp);
        if (false === $info || !isset(self::IMAGE_TYPES[$info[2]]) || self::IMAGE_TYPES[$info[2]] !== $mime) {
            return $fail('The file is not a valid image.');
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_DIMENSION || $info[1] > self::MAX_DIMENSION) {
            return $fail(sprintf('The image must be at most %d pixels wide and high.', self::MAX_DIMENSION));
        }

        // Refuse image/code polyglots outright. The file is served as a static
        // image and never executed, but there is no reason to keep one.
        $bytes = file_get_contents($tmp);
        if (false === $bytes || preg_match('/<\?php|<script/i', $bytes)) {
            return $fail('The file contains code and was refused.');
        }

        return ['ok' => true, 'error' => null, 'mime' => $mime, 'ext' => self::ALLOWED[$mime]];
    }

    /**
     * A fresh random stored name for the given extension.
     */
    public static function randomName(string $ext): string
    {
        if (!in_array($ext, self::ALLOWED, true)) {
            throw new \InvalidArgumentException('Extension not allowed.');
        }

        return 'sp-'.bin2hex(random_bytes(16)).'.'.$ext;
    }

    public static function isOwnName(string $name): bool
    {
        return 1 === preg_match(self::NAME_PATTERN, $name);
    }

    /**
     * Validate and store an upload. Returns the stored name.
     *
     * @param bool $requireUploaded true in web requests (move_uploaded_file);
     *                              false only for the offline check
     *
     * @throws \RuntimeException with a user-facing message
     */
    public static function store(array $file, string $dir, bool $requireUploaded = true): string
    {
        $result = self::validate($file);
        if (!$result['ok']) {
            throw new \RuntimeException($result['error']);
        }

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('The image folder could not be created.');
        }

        $name = self::randomName($result['ext']);
        $target = rtrim($dir, '/').'/'.$name;

        if ($requireUploaded) {
            $moved = is_uploaded_file($file['tmp_name']) && move_uploaded_file($file['tmp_name'], $target);
        } else {
            $moved = copy($file['tmp_name'], $target);
        }
        if (!$moved) {
            throw new \RuntimeException('The image could not be saved.');
        }

        @chmod($target, 0644);

        return $name;
    }

    /**
     * Stored static page images, newest first.
     *
     * @return array list of ['name' => string, 'size' => int, 'mtime' => int]
     */
    public static function listImages(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $images = [];
        foreach (scandir($dir) ?: [] as $name) {
            $path = $dir.'/'.$name;
            if (self::isOwnName($name) && is_file($path) && !is_link($path)) {
                $images[] = ['name' => $name, 'size' => (int) filesize($path), 'mtime' => (int) filemtime($path)];
            }
        }

        usort($images, function ($a, $b) {
            return $b['mtime'] <=> $a['mtime'];
        });

        return $images;
    }

    /**
     * Delete one stored image. Only names this service created are accepted.
     */
    public static function delete(string $dir, string $name): bool
    {
        if (!self::isOwnName($name)) {
            return false;
        }

        $path = rtrim($dir, '/').'/'.$name;
        if (!is_file($path) || is_link($path)) {
            return false;
        }

        return @unlink($path);
    }

    /**
     * Folder on disk, from app.yml "static: path" exactly as upstream reads it:
     * a value starting with "uploads" is relative to the web root.
     */
    public static function directory(): string
    {
        $path = (string) \sfConfig::get('app_static_path', self::DEFAULT_PATH);
        if ('' === $path) {
            $path = self::DEFAULT_PATH;
        }

        if (0 === strpos($path, 'uploads')) {
            return rtrim(\sfConfig::get('sf_web_dir'), '/').'/'.rtrim($path, '/');
        }

        return rtrim($path, '/');
    }

    /**
     * Public URL of a stored image, from app.yml "static: alias".
     */
    public static function url(string $name): string
    {
        $alias = (string) \sfConfig::get('app_static_alias', self::DEFAULT_ALIAS);
        if ('' === $alias) {
            $alias = self::DEFAULT_ALIAS;
        }

        return rtrim($alias, '/').'/'.rawurlencode($name);
    }
}
