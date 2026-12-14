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
 * Export files are made by a background job or sent past Symfony's response, where
 * neither step can see them, so these readers cannot export at all.
 *
 * ponytail: ready-made files on disk, such as a finding aid, are not covered.
 */
class SiteNameGuard
{
    public const SETTING = 'site_names_restricted';
    public const PUBLIC_SETTING = 'site_names_public';
    /** '1': readers may search by a site name they already know */
    public const SEARCH_SETTING = 'site_names_searchable';
    /** '1': only the places in PLACES_SETTING are shown */
    public const PLACES_HIDDEN_SETTING = 'site_places_restricted';
    public const PLACES_SETTING = 'site_places_public';
    private const PLACES = 42; // QubitTaxonomy::PLACE_ID
    private const ACTOR_TYPES = 32; // QubitTaxonomy::ACTOR_ENTITY_TYPE_ID
    private const CACHE_SECONDS = 300;
    private const SEARCH_KEYS = '/^(query|q|s|sq\d+|subquery|term|terms|keywords?|search\w*|name|title|prefix|filter)$/i';

    /** authority search fields without directions */
    private const SAFE_FIELDS = [
        'authorizedFormOfName', 'parallelNames', 'otherNames', 'datesOfExistence', 'history', 'legalStatus', 'generalContext',
        'institutionResponsibleIdentifier', 'sources', 'descriptionIdentifier', 'occupation', 'subject', 'maintenanceNotes',
    ];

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
        $byName = '1' === self::setting(self::SEARCH_SETTING);
        $fix = static function (array $values) use (&$fix, $restricted, $isGet, $completes, $byName): array {
            foreach ($values as $key => $value) {
                if (is_array($value)) {
                    $values[$key] = $fix($value);
                } elseif (is_string($value)) {
                    // A form sends back the addresses it was given
                    if (str_contains($value, 'site-')) {
                        $value = self::index()->decode($value);
                    }
                    if ($restricted && preg_match($isGet ? self::SEARCH_KEYS : '/^(query|q)$/i', (string) $key)) {
                        $value = self::index()->cleanSearch($value, $completes, $byName);
                    }
                    $values[$key] = $value;
                }
            }

            return $values;
        };
        if ($restricted && LocalityFieldRedactor::enabled()) {
            $fix = self::searchNamesOnly($fix);
        }
        $_GET = $fix($_GET);
        $_POST = $fix($_POST);
        \Closure::bind(function () use ($fix) {
            $this->getParameters = $fix($this->getParameters ?? []);
            $this->postParameters = $fix($this->postParameters ?? []);
            foreach (array_merge($this->getParameters, $this->postParameters) as $key => $value) {
                if ($this->parameterHolder->has($key) || preg_match('/^(subqueryField|sf\d+)$/', (string) $key)) {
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

    /**
     * The authority search also looks inside the field with the directions, and a hit
     * would tell where a site is. Searching by code stays as it was.
     */
    private static function searchNamesOnly(\Closure $fix): \Closure
    {
        return static function (array $values) use ($fix): array {
            $values = $fix($values);
            foreach ($values as $key => $text) {
                if (!is_string($text) || '' === trim($text) || !preg_match('/^(subquery|query|sq(\d+))$/', (string) $key, $m) || self::index()->isCode($text)) {
                    continue;
                }
                $field = isset($m[2]) ? 'sf'.$m[2] : 'subqueryField';
                if (!in_array($values[$field] ?? '', self::SAFE_FIELDS, true)
                    && preg_match('~/(actor|authority)\w*/browse|/actor\b~i', (string) ($_SERVER['REQUEST_URI'] ?? ''))) {
                    $values[$field] = 'authorizedFormOfName';
                }
            }

            return $values;
        };
    }

    private static function refuseExport(\sfEvent $event): void
    {
        $action = (string) $event['action'];
        if ('exportCheck' === $action || !preg_match('/export|offlinepackage/i', $event['module'].' '.$action)) {
            return;
        }
        $text = 'Exports are available only to editors and to people approved to see site names.';
        http_response_code(403);
        $request = \sfContext::getInstance()->getRequest();
        if ($request->isXmlHttpRequest() || ('clipboard' === $event['module'] && $request->isMethod('POST'))) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $text]);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo self::notice('Export is not available', $text);
        }
        exit;
    }

    private static function notice(string $title, string $text): string
    {
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>'.$title.'</title></head><body>'
            .'<main><h1>'.$title.'</h1><p>'.$text.'</p><p><a href="/">Home</a></p></main></body></html>';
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
        self::refuseExport($event);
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
                return self::notice(
                    'This form contains protected site names',
                    'Only editors and administrators can edit it, because saving it here would replace the names with codes.'
                );
            }

            // Even as a code, an entry here would confirm what was typed
            // The history of an institution or collector may say where someone was born
            $about = in_array(\sfContext::getInstance()->getModuleName(), ['repository', 'sfIsdiahPlugin'], true);

            return $index->mask(self::suggests() ? $index->dropEntries($content) : $content, !$about);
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

    /** Saved from the settings page; counts from the next request. @param array $values setting => value */
    public static function save(array $values): bool
    {
        $ok = true;
        foreach ($values as $key => $value) {
            $ok = \AtomExtensions\Services\AhgSettingsService::set($key, (string) $value, 'site_record') && $ok;
        }
        self::forget();

        return $ok;
    }

    public static function setting(string $key): string
    {
        return (string) \AtomExtensions\Services\AhgSettingsService::get($key, '');
    }

    /** "a; b" or one on each line */
    public static function names(string $list): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[;\r\n]+/', $list) ?: []))));
    }

    private static function places()
    {
        return DB::table('term as t')->join('term_i18n as ti', 'ti.id', '=', 't.id')
            ->where('t.taxonomy_id', self::PLACES)->whereNotNull('ti.name');
    }

    /**
     * The places that stay visible. Until an administrator has saved a list: the top
     * places that have places below them (countries), and the same one level down
     * (provinces), without sites.
     */
    public static function publicPlaces(): array
    {
        $saved = self::setting(self::PLACES_SETTING);
        if ('' !== trim($saved)) {
            return self::names($saved);
        }
        $all = self::places()->select('t.id', 't.parent_id', 'ti.name')->get();
        $ids = $parents = [];
        foreach ($all as $p) {
            $ids[$p->id] = $p->parent_id;
            $parents[$p->parent_id] = true;
        }
        $sites = array_flip(array_map(static fn ($n) => mb_strtolower(trim((string) $n)), DB::table('actor_i18n')->whereIn('id', self::siteIds())->pluck('authorized_form_of_name')->all()));
        $names = [];
        foreach ($all as $p) {
            $top = !isset($ids[$p->parent_id]);
            $second = !$top && !isset($ids[$ids[$p->parent_id]]);
            if (($top || $second) && isset($parents[$p->id]) && !isset($sites[mb_strtolower(trim($p->name))])) {
                $names[] = trim($p->name);
            }
        }
        $names = array_values(array_unique($names));
        sort($names);

        return $names;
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

        $allowed = self::names(self::setting(self::PUBLIC_SETTING));
        if ('1' !== self::setting(self::PLACES_HIDDEN_SETTING)) {
            return SiteNameIndex::build($sites, $terms, $vocabulary, $allowed);
        }

        $visible = array_flip(array_map('mb_strtolower', array_merge(self::publicPlaces(), $allowed)));
        $places = self::places()->leftJoin('slug as sl', 'sl.object_id', '=', 't.id')->select('t.id', 'ti.name', 'sl.slug')->get()
            ->filter(static fn ($p) => !isset($visible[mb_strtolower(trim($p->name))]))
            ->map(static fn ($p) => (array) $p)->values()->all();
        $people = DB::table('term_i18n as ti')->join('term as t', 't.id', '=', 'ti.id')
            ->where('t.taxonomy_id', '<>', self::PLACES)->whereNotNull('ti.name')->distinct()->pluck('ti.name')
            ->merge(DB::table('actor_i18n')->whereNotIn('id', self::siteIds())
                ->whereNotNull('authorized_form_of_name')->pluck('authorized_form_of_name'))
            ->merge(DB::table('contact_information as c')->join('contact_information_i18n as ci', 'ci.id', '=', 'c.id')
                ->join('repository as r', 'r.id', '=', 'c.actor_id')->whereNotNull('ci.city')->pluck('ci.city')) // an address is no site
            ->merge(array_keys($visible))->all();

        return SiteNameIndex::build($sites, $terms, $vocabulary, $allowed, $places, $people);
    }
}
