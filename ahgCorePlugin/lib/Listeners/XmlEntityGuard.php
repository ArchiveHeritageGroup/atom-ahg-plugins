<?php

namespace AhgCore\Listeners;

/**
 * Keeps uploaded XML from pulling in other files (XXE).
 *
 * PHP asks one place before it opens anything for an XML document; this answers for every parser
 * in the process:
 *   - the file our own code asked to open: yes;
 *   - a DTD, entity set or schema that AtoM ships (its XML catalogue, or a schema file inside the
 *     AtoM folder): yes, always the local copy;
 *   - anything else an XML document asks for: no.
 * Entities whose text is in the document itself still work.
 */
class XmlEntityGuard
{
    private const SCHEMA_FILES = ['dtd', 'ent', 'mod', 'xsd', 'xsl', 'xslt'];

    private static string $root = '';
    private static ?array $catalog = null;

    public static function register(string $rootDir): void
    {
        self::$root = (string) realpath($rootDir);
        libxml_set_external_entity_loader([self::class, 'resolve']);
    }

    /** @return null|string the file to open, or null to refuse */
    public static function resolve($public, $system, $context)
    {
        $system = (string) $system;

        // Our own code opening a file: load($file), schemaValidate($file), simplexml_load_file($file) ...
        // A string parser (loadXML and the like) never matches, so whatever it asks for is the document's wish.
        $caller = debug_backtrace(0, 2)[1] ?? [];
        $opened = $caller['args'][0] ?? null;
        if (is_string($opened) && !in_array($caller['function'] ?? '', ['loadXML', 'simplexml_load_string', 'schemaValidateSource'], true)
            && self::path($opened) === self::path($system)) {
            return $opened;
        }

        $catalog = self::catalog();
        $local = $catalog[$system] ?? $catalog[self::publicId((string) $public)] ?? null;
        if (null === $local && in_array(strtolower(pathinfo(self::path($system), PATHINFO_EXTENSION)), self::SCHEMA_FILES, true)) {
            $file = realpath(self::path($system));
            $local = $file && '' !== self::$root && 0 === strpos($file, self::$root.'/') ? $file : null;
            // A web address of a file AtoM ships too (the MARC stylesheets do this): use that copy.
            foreach (null === $local && preg_match('~^https?://~i', $system) ? ['xslt', 'xsd', 'dtd', 'ent'] : [] as $dir) {
                $local = $local ?? (realpath(self::$root.'/data/'.$dir.'/'.basename(self::path($system))) ?: null);
            }
        }
        if (null === $local) {
            error_log('XML: refused to open an external file named in a document: '.substr(preg_replace('/[^\x20-\x7e]/', '?', $system), 0, 200));
        }

        return $local;
    }

    /** A local path without file:// and URL encoding; other addresses unchanged. */
    private static function path(string $name): string
    {
        if (0 === stripos($name, 'file:')) {
            $name = preg_replace('~^file:(//(localhost)?(?=/))?~i', '', $name);
        }
        if (false === strpos($name, '://')) {
            $name = file_exists($name) ? $name : rawurldecode($name);
            $name = realpath($name) ?: $name;
        }

        return $name;
    }

    private static function publicId(string $id): string
    {
        return 'public:'.trim(preg_replace('/\s+/', ' ', $id));
    }

    /** AtoM's data/xml/catalog.xml as [address or public id => local file]. */
    private static function catalog(): array
    {
        if (null === self::$catalog) {
            self::$catalog = [];
            $dir = self::$root.'/data/xml';
            $xml = is_readable($dir.'/catalog.xml') ? (string) file_get_contents($dir.'/catalog.xml') : '';
            preg_match_all('~<(system|public)\s+(?:systemId|publicId)=(["\'])(.*?)\2\s+uri=(["\'])(.*?)\4~s', $xml, $rows, PREG_SET_ORDER);
            foreach ($rows as $row) {
                if ($file = realpath($dir.'/'.$row[5])) {
                    self::$catalog['public' === $row[1] ? self::publicId($row[3]) : $row[3]] = $file;
                }
            }
        }

        return self::$catalog;
    }
}
