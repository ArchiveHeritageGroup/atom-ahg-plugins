<?php

declare(strict_types=1);

namespace AhgSiteRecordPlugin\Listeners;

use AhgSiteRecordPlugin\Services\LocalityVisibilityService;
use AhgSiteRecordPlugin\Services\SiteNameIndex;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Shows the site code instead of the site name to everyone except editors and
 * administrators (the same readers who may see exact positions).
 *
 * A site name sits in many places: the authority record, the place term, their web
 * addresses, filters, lists, exports and API answers. Base AtoM and several plugins
 * draw those, so this works on what every one of them has in common, the request
 * and the response, rather than on each screen:
 *
 *   in   - an address such as /site-rsa-lnr1 is turned back into the real one; the
 *          real one answers "not found"; a search for a protected name finds nothing
 *   out  - names and addresses in the finished page are replaced by the code
 *
 * OFF until an administrator ticks the box at /site-record/settings.
 *
 * ponytail: pages sent with exit/echo past Symfony's response, and files on disk,
 * are not covered; give such an exporter its own call to mask().
 */
class SiteNameGuard
{
    public const SETTING = 'site_names_restricted';
    public const PUBLIC_SETTING = 'site_names_public';
    private const PLACES = 42; // QubitTaxonomy::PLACE_ID
    private const ACTOR_TYPES = 32; // QubitTaxonomy::ACTOR_ENTITY_TYPE_ID
    private const CACHE_SECONDS = 300;
    private const SEARCH_KEYS = '/^(query|q|s|sq\d+|subquery|term|terms|keywords?|search\w*|name|title|prefix|filter)$/i';

    private static ?bool $enabled = null;
    private static ?SiteNameIndex $index = null;
    private static bool $refused = false;
    /** the address as the reader asked for it */
    private static ?string $requested = null;

    public static function connect(\sfEventDispatcher $dispatcher): void
    {
        $dispatcher->connect('routing.load_configuration', [self::class, 'onRouting']);
        $dispatcher->connect('context.load_factories', [self::class, 'onRequest']);
        $dispatcher->connect('controller.change_action', [self::class, 'onAction']);
        $dispatcher->connect('response.filter_content', [self::class, 'onContent']);
    }

    /**
     * /site-rsa-lnr1 becomes the record's real address. Runs after the request
     * exists and before AtoM reads its path to choose a page.
     */
    public static function onRouting(\sfEvent $event): void
    {
        self::$requested ??= (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (!str_contains(self::$requested, 'site-') || !self::enabled()) {
            return;
        }
        foreach (['REQUEST_URI', 'PATH_INFO', 'QUERY_STRING'] as $key) {
            if (isset($_SERVER[$key])) {
                $_SERVER[$key] = self::index()->decode((string) $_SERVER[$key]);
            }
        }
    }

    public static function onRequest(\sfEvent $event): void
    {
        if (!self::enabled()) {
            return;
        }
        $context = $event->getSubject();
        $request = $context->getRequest();
        if (!$request instanceof \sfWebRequest) {
            return;
        }

        // A saved name counts at once, not only when the five minutes are up
        if (isset($_POST['authorizedFormOfName']) || isset($_POST['name'])) {
            register_shutdown_function(static fn () => self::forget());
        }

        $restricted = self::restricted();
        $isGet = $request->isMethod('GET') || $request->isMethod('HEAD');
        $completes = self::suggests();
        $fix = static function (array $values) use (&$fix, $restricted, $isGet, $completes): array {
            foreach ($values as $key => $value) {
                if (is_array($value)) {
                    $values[$key] = $fix($value);
                } elseif (is_string($value)) {
                    // A form sends back the addresses it was given
                    if (str_contains($value, 'site-')) {
                        $value = self::index()->decode($value);
                    }
                    if ($restricted && preg_match($isGet ? self::SEARCH_KEYS : '/^(query|q)$/i', (string) $key)) {
                        $value = self::index()->cleanSearch($value, $completes);
                    }
                    $values[$key] = $value;
                }
            }

            return $values;
        };
        $_GET = $fix($_GET);
        $_POST = $fix($_POST);
        \Closure::bind(function () use ($fix) {
            $this->getParameters = $fix($this->getParameters ?? []);
            $this->postParameters = $fix($this->postParameters ?? []);
            foreach (array_merge($this->getParameters, $this->postParameters) as $key => $value) {
                if ($this->parameterHolder->has($key)) {
                    $this->parameterHolder->set($key, $value);
                }
            }
        }, $request, \sfWebRequest::class)();

        if ($restricted && !headers_sent()) {
            // A redirect carries its address in a header, which no content filter sees
            header_register_callback(static function () {
                foreach (headers_list() as $header) {
                    if (0 === stripos($header, 'Location:')) {
                        header(self::index()->mask($header), true);
                    }
                }
            });
        }
    }

    /** The real address would confirm the name, so it does not exist for these readers. */
    public static function onAction(\sfEvent $event): void
    {
        if (self::$refused || !self::enabled() || !self::restricted()) {
            return;
        }
        $path = (string) parse_url(self::$requested ?? (string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (self::index()->pathNamesSite($path)) {
            self::$refused = true;

            throw new \sfError404Exception('Not found');
        }
    }

    public static function onContent(\sfEvent $event, $content)
    {
        if (!is_string($content) || '' === $content || !self::enabled() || !self::restricted()) {
            return $content;
        }
        $type = $event->getSubject() instanceof \sfWebResponse ? (string) $event->getSubject()->getContentType() : 'text/html';
        if (!preg_match('~text|html|json|xml|javascript|csv~i', $type)) {
            return $content;
        }

        try {
            $index = self::index();
            if (self::currentUser()?->isAuthenticated() && self::formHoldsName($content, $index)) {
                return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Protected site names</title></head><body>'
                    .'<main><h1>This form contains protected site names</h1>'
                    .'<p>Only editors and administrators can edit it, because saving it here would replace the names with codes.</p>'
                    .'<p><a href="/">Home</a></p></main></body></html>';
            }

            // Even as a code, an entry here would confirm what was typed
            return $index->mask(self::suggests() ? $index->dropEntries($content) : $content);
        } catch (\Throwable $e) {
            // Closed, not open: a fault here must not publish the names
            error_log('Site name guard: '.$e->getMessage());

            return 'This page is temporarily unavailable.';
        }
    }

    /** A name inside an editable field would be saved back as its code. */
    private static function formHoldsName(string $html, SiteNameIndex $index): bool
    {
        if (!preg_match_all('~<form\b[^>]*\bmethod=["\']?post\b.*?</form>~is', $html, $forms)) {
            return false;
        }
        foreach ($forms[0] as $form) {
            preg_match_all('~<textarea\b[^>]*>(.*?)</textarea>~is', $form, $areas);
            preg_match_all('~<input\b(?![^>]*\btype=["\']?(?:hidden|submit|button|checkbox|radio|search)\b)[^>]*?\bvalue="([^"]*)"~i', $form, $inputs);
            foreach (array_merge($areas[1], $inputs[1]) as $value) {
                if ($index->mask($value) !== $value) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Suggestion lists finish a word as it is typed. */
    private static function suggests(): bool
    {
        return false !== stripos((string) ($_SERVER['REQUEST_URI'] ?? ''), 'autocomplete');
    }

    private static function restricted(): bool
    {
        return !LocalityVisibilityService::userHasClearance();
    }

    private static function currentUser()
    {
        return \sfContext::hasInstance() ? \sfContext::getInstance()->getUser() : null;
    }

    public static function enabled(): bool
    {
        if (null === self::$enabled) {
            try {
                self::$enabled = '1' === (string) \AtomExtensions\Services\AhgSettingsService::get(self::SETTING, '0');
            } catch (\Throwable $e) {
                return false;
            }
        }

        return self::$enabled;
    }

    public static function index(): SiteNameIndex
    {
        if (null !== self::$index) {
            return self::$index;
        }
        $key = self::cacheKey();
        $apcu = function_exists('apcu_enabled') && apcu_enabled();
        if ($apcu) {
            $hit = apcu_fetch($key);
            if ($hit instanceof SiteNameIndex) {
                return self::$index = $hit;
            }
        }
        self::$index = self::load();
        if ($apcu) {
            apcu_store($key, self::$index, self::CACHE_SECONDS);
        }

        return self::$index;
    }

    /**
     * A site is an authority record of the type "Site", or one with a site record.
     * The type alone is enough, so a site added in the browser is protected without
     * anyone having to do more.
     */
    private static function siteIds()
    {
        return DB::table('actor as x')->select('x.id')
            ->whereIn('x.entity_type_id', DB::table('term as t')->join('term_i18n as ti', 'ti.id', '=', 't.id')
                ->where('t.taxonomy_id', self::ACTOR_TYPES)->where('ti.name', 'Site')->select('t.id'))
            ->orWhereIn('x.id', DB::table('ahg_site_record')->select('actor_id'));
    }

    /** Saved from the settings page; counts from the next request. */
    public static function save(bool $restricted, string $publicNames): bool
    {
        $ok = \AtomExtensions\Services\AhgSettingsService::set(self::SETTING, $restricted ? '1' : '0', 'site_record')
            && \AtomExtensions\Services\AhgSettingsService::set(self::PUBLIC_SETTING, $publicNames, 'site_record');
        self::forget();

        return $ok;
    }

    private static function forget(): void
    {
        if (function_exists('apcu_enabled') && apcu_enabled()) {
            apcu_delete(self::cacheKey());
        }
    }

    /** @return array [number of sites, names of the sites without a code] */
    public static function summary(): array
    {
        $coded = $uncoded = $ids = [];
        foreach (DB::table('actor as a')->join('actor_i18n as ai', 'ai.id', '=', 'a.id')
            ->whereIn('a.id', self::siteIds())->whereNotNull('ai.authorized_form_of_name')
            ->select('a.id', 'ai.authorized_form_of_name as name', 'a.corporate_body_identifiers as code')->get() as $r) {
            $ids[$r->id] = true;
            $name = trim((string) preg_replace('/\s+/', ' ', $r->name));
            if ('' !== trim((string) $r->code)) {
                $coded[$name] = true;
            } else {
                $uncoded[$name] = $name;
            }
        }
        // A duplicate of a coded site shows that site's code
        $uncoded = array_values(array_diff_key($uncoded, $coded));
        sort($uncoded);

        return [count($ids), $uncoded];
    }

    private static function cacheKey(): string
    {
        return 'ahg_site_names:'.md5(__FILE__.(string) @filemtime(__DIR__.'/../Services/SiteNameIndex.php'));
    }

    private static function load(): SiteNameIndex
    {
        $other = [];
        foreach (DB::table('other_name as o')
            ->whereIn('o.object_id', self::siteIds())
            ->join('other_name_i18n as oi', 'oi.id', '=', 'o.id')
            ->whereNotNull('oi.name')->select('o.object_id as actor_id', 'oi.name')->get() as $row) {
            $other[(int) $row->actor_id][] = (string) $row->name;
        }

        $sites = DB::table('actor as a')
            ->whereIn('a.id', self::siteIds())
            ->join('actor_i18n as ai', 'ai.id', '=', 'a.id')
            ->leftJoin('slug as sl', 'sl.object_id', '=', 'a.id')
            ->whereNotNull('ai.authorized_form_of_name')
            ->select('a.id', 'ai.authorized_form_of_name as name', 'a.corporate_body_identifiers as code', 'sl.slug')
            ->get()->map(fn ($r) => (array) $r + ['other' => $other[(int) $r->id] ?? []])->all();

        // Anything else named after a site gives the name away in its address:
        // its place term above all, but also a subject, a person or a collection
        $named = static fn ($table, $column) => DB::table($table.' as n')
            ->join('slug as sl', 'sl.object_id', '=', 'n.id')
            ->whereNotNull('n.'.$column)->select('n.id', 'n.'.$column.' as name', 'sl.slug');
        $terms = $named('term_i18n', 'name')
            ->join('term as t', 't.id', '=', 'n.id')->orderByRaw('t.taxonomy_id = '.self::PLACES.' desc')->get()
            ->merge($named('actor_i18n', 'authorized_form_of_name')->whereNotIn('n.id', self::siteIds())->get())
            ->map(fn ($r) => (array) $r)->all();

        $vocabulary = DB::table('term_i18n')->whereNotNull('name')->distinct()->pluck('name')
            ->merge(DB::table('actor_i18n as ai')->whereNotIn('ai.id', self::siteIds())
                ->whereNotNull('ai.authorized_form_of_name')->pluck('ai.authorized_form_of_name'))
            ->all();

        $allowed = array_filter(array_map('trim', preg_split('/[;\r\n]+/', (string) \AtomExtensions\Services\AhgSettingsService::get(self::PUBLIC_SETTING, '')) ?: []));

        return SiteNameIndex::build($sites, $terms, $vocabulary, $allowed);
    }
}
