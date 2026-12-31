<?php

namespace AhgChatbotPlugin\Services;

use AtomExtensions\Services\Search\SearchAccessFilterService;
use Illuminate\Database\Capsule\Manager as DB;

require_once __DIR__.'/ChatbotKeywordSearch.php';

/**
 * Finds the catalogue records a question is about, and only ones this visitor
 * may see.
 *
 * Three paths, merged by reciprocal rank fusion: gateway-fed vector search
 * (Qdrant) over descriptions, the same over passages of digital object text
 * (transcripts), and keyword search - AtoM's Elasticsearch index by default
 * (names, reference codes, years, transcripts), MySQL FULLTEXT on title and
 * scope as the fallback (chatbot_keyword_backend). No index decides visibility. Every
 * hit is re-checked when it is used (visibleOnly), because the vector index can
 * hold records unpublished or restricted since it was built.
 */
class ChatbotRetriever
{
    private const PUBLICATION_STATUS_TYPE_ID = 158;
    private const PUBLICATION_STATUS_PUBLISHED_ID = 160;
    private const MASTER_USAGE_ID = 140;
    private const THUMBNAIL_USAGE_ID = 142;
    private const CREATION_EVENT_TYPE_ID = 111;

    /** Records handed to the model. */
    public const MAX_RECORDS = 6;

    /** Matching passages of a record's digital object text given to the model. */
    private const PASSAGES_PER_RECORD = 2;

    /** Fetched per path before filtering, so dropped hits still leave enough. */
    private const CANDIDATES = 18;

    /**
     * @param string|null $pageSlug slug of the record the visitor is looking at;
     *                              when visible it leads the context, so "who
     *                              made this?" means this record
     *
     * @return array<int,object> rows: id, identifier, title, scope_and_content, slug, thumbnail
     */
    public static function retrieve(string $question, string $culture, ?int $userId, ?string $pageSlug = null): array
    {
        $ids = [];
        if (null !== $pageSlug && '' !== $pageSlug) {
            $pageId = (int) DB::table('slug')->where('slug', $pageSlug)->value('object_id');
            if ($pageId > 1) {
                $ids[] = $pageId;
            }
        }

        // Passages from digital object text (PDF / OCR transcripts), keyed by
        // the description they belong to.
        $passages = [];
        $described = $inText = [];
        try {
            $index = new ChatbotVectorIndex();
            $described = $index->search($question, self::CANDIDATES);
            foreach ($index->searchText($question, self::CANDIDATES) as $hit) {
                $inText[] = $hit['object_id'];
                if (count($passages[$hit['object_id']] ?? []) < self::PASSAGES_PER_RECORD) {
                    $passages[$hit['object_id']][] = $hit['text'];
                }
            }
        } catch (\Throwable $e) {
            error_log('chatbot.semantic_failed: '.$e->getMessage());
        }
        [$keyword, $keywordPassages] = self::keywordIds($question, $culture, $userId);
        foreach ($keywordPassages as $id => $texts) {
            foreach ($texts as $t) {
                if (count($passages[$id] ?? []) < self::PASSAGES_PER_RECORD) {
                    $passages[$id][] = $t;
                }
            }
        }
        // Fused, so a strong exact-name match is not pushed below every weaker
        // meaning match, and a record found by two paths rises. Ties go to the
        // keyword list, which is where exact codes and names come from.
        $ids = array_merge($ids, self::fuse($keyword, $described, array_values(array_unique($inText))));

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $visible = array_slice(self::visibleOnly($ids, $userId), 0, self::MAX_RECORDS);

        // Passages are attached only after the visibility check: text from a
        // hidden record never reaches the context.
        $rows = self::hydrate($visible, $culture);
        foreach ($rows as $r) {
            $id = (int) $r->id;
            $r->title = self::maskPii($id, $r->title);
            $r->scope_and_content = self::maskPii($id, $r->scope_and_content);
            // Document text only where this visitor may open the document itself:
            // a readable description can still have a master they may not see.
            $r->passages = isset($passages[$id]) && self::canReadText($id)
                ? array_values(array_filter(array_map(static fn ($t) => self::maskPii($id, $t), $passages[$id]), static fn ($t) => '' !== (string) $t))
                : [];
        }

        return $rows;
    }

    /**
     * Mask personal information flagged by the privacy plugin, when it is
     * installed. Record pages masked it but the chatbot did not, so an ID
     * number could be quoted back. Optional: without ahgPrivacyPlugin the
     * text is returned unchanged.
     */
    public static function maskPii(int $objectId, ?string $text): ?string
    {
        static $loaded = null;
        if (null === $loaded) {
            $file = dirname(__DIR__, 3).'/ahgPrivacyPlugin/lib/Service/PiiMaskingService.php';
            $loaded = class_exists('ahgPrivacyPlugin\\Service\\PiiMaskingService', false) || (is_file($file) && (require_once $file) && class_exists('ahgPrivacyPlugin\\Service\\PiiMaskingService', false));
        }
        if (!$loaded || null === $text || '' === $text) {
            return $text;
        }
        try {
            // forceShow=true skips the administrator bypass: the chatbot is public.
            return \ahgPrivacyPlugin\Service\PiiMaskingService::mask($objectId, $text, true);
        } catch (\Throwable $e) {
            // Withhold rather than quote unmasked text.
            return '';
        }
    }

    /** Whether the visitor may read the master file whose text the passages come from. */
    private static function canReadText(int $objectId): bool
    {
        try {
            $masterId = (int) DB::table('digital_object')->where('object_id', $objectId)->whereNull('parent_id')->value('id');

            return $masterId > 0 && \AtomExtensions\Services\RecordAccess::canReadFile($masterId);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Keep only ids this user may see: published, and not restricted by
     * security classification, donor agreement or full embargo. Order is kept.
     *
     * FAILS CLOSED: if visibility cannot be established, nothing is returned.
     * The alternative is a public assistant quoting a record it should never
     * have seen.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    public static function visibleOnly(array $ids, ?int $userId): array
    {
        if ([] === $ids) {
            return [];
        }

        try {
            $published = array_flip(array_map('intval', DB::table('status')
                ->whereIn('object_id', $ids)
                ->where('type_id', self::PUBLICATION_STATUS_TYPE_ID)
                ->where('status_id', self::PUBLICATION_STATUS_PUBLISHED_ID)
                ->pluck('object_id')->all()));

            $restricted = array_flip(array_map('intval', array_merge(
                SearchAccessFilterService::getInstance()->getRestrictedObjectIds($userId),
                self::icipBlocked($ids),
                self::odrlBlocked($ids)
            )));

            $kept = array_values(array_filter($ids, static fn ($id) => isset($published[$id]) && !isset($restricted[$id])));

            // AtoM's own group and user permissions (security review, 3 Dec
            // 2026): a published record denied to this visitor was still quoted.
            // Records excluded from AI processing (catalogue#334) are never quoted.
            return \AtomFramework\Services\AI\AiExclusionService::allowedIds(\AtomExtensions\Services\RecordAccess::readableRecordIds($kept));
        } catch (\Throwable $e) {
            error_log('chatbot.visibility_check_failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Ids under an active ICIP (Indigenous cultural and intellectual property)
     * protection: an access restriction of any type, or a cultural notice
     * whose type blocks access - on the record itself, or on an ancestor whose
     * entry applies to descendants. SearchAccessFilterService does not cover
     * these. The chatbot cannot run the notice-acknowledgement step, so it
     * leaves such records out for everyone.
     *
     * Reads ahgICIPPlugin's tables when they exist; throws on any other
     * failure so visibleOnly() fails closed.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    private static function icipBlocked(array $ids): array
    {
        $schema = DB::getSchemaBuilder();
        if (!$schema->hasTable('icip_access_restriction')) {
            return [];
        }

        $today = date('Y-m-d');
        $active = static function ($q, string $alias) use ($today) {
            $q->where(static fn ($w) => $w->whereNull("{$alias}.start_date")->orWhere("{$alias}.start_date", '<=', $today))
                ->where(static fn ($w) => $w->whereNull("{$alias}.end_date")->orWhere("{$alias}.end_date", '>=', $today));
        };
        // The candidate, or an ancestor (nested set) whose entry covers descendants.
        $covering = static fn (string $table, string $alias) => DB::table('information_object as c')
            ->join('information_object as a', static fn ($j) => $j->on('a.lft', '<=', 'c.lft')->on('a.rgt', '>=', 'c.rgt'))
            ->join("{$table} as {$alias}", "{$alias}.information_object_id", '=', 'a.id')
            ->whereIn('c.id', $ids)
            ->where(static fn ($w) => $w->whereColumn('a.id', 'c.id')->orWhere("{$alias}.applies_to_descendants", 1));

        $blocked = $covering('icip_access_restriction', 'r')
            ->where(static fn ($q) => $active($q, 'r'))
            ->distinct()->pluck('c.id')->all();

        if ($schema->hasTable('icip_cultural_notice')) {
            $blocked = array_merge($blocked, $covering('icip_cultural_notice', 'n')
                ->join('icip_cultural_notice_type as t', 't.id', '=', 'n.notice_type_id')
                ->where('t.is_active', 1)->where('t.blocks_access', 1)
                ->where(static fn ($q) => $active($q, 'n'))
                ->distinct()->pluck('c.id')->all());
        }

        return array_map('intval', $blocked);
    }

    /**
     * Ids carrying an ODRL "use" prohibition (ahgResearchPlugin's
     * research_rights_policy) - the same rule ahgPortableExportPlugin's
     * DisclosureGate applies. Reads the table when it exists; throws on any
     * other failure so visibleOnly() fails closed.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    private static function odrlBlocked(array $ids): array
    {
        if (!DB::getSchemaBuilder()->hasTable('research_rights_policy')) {
            return [];
        }

        return array_map('intval', DB::table('research_rights_policy')
            ->whereIn('target_type', ['archival_description', 'information_object'])
            ->where('policy_type', 'prohibition')
            ->where('action_type', 'use')
            ->whereIn('target_id', $ids)
            ->pluck('target_id')->all());
    }

    /**
     * Reciprocal rank fusion: each list adds 1/(k + rank) to an id's score.
     * Ties keep the order ids were first seen.
     *
     * @param int[] ...$lists ranked ids, best first
     *
     * @return int[]
     */
    public static function fuse(array ...$lists): array
    {
        $k = 60;
        $score = $first = [];
        $seen = 0;
        foreach ($lists as $list) {
            foreach (array_values(array_unique(array_map('intval', $list))) as $rank => $id) {
                $score[$id] = ($score[$id] ?? 0) + 1 / ($k + $rank + 1);
                $first[$id] ??= $seen++;
            }
        }
        uksort($score, static fn ($a, $b) => [$score[$b], $first[$a]] <=> [$score[$a], $first[$b]]);

        return array_keys($score);
    }

    /**
     * Keyword path. chatbot_keyword_backend: auto (default) = the search index,
     * MySQL when the index cannot be reached; elasticsearch = the index only;
     * mysql = MySQL only.
     *
     * @return array{0:int[],1:array<int,string[]>}
     */
    private static function keywordIds(string $question, string $culture, ?int $userId): array
    {
        $backend = strtolower((string) \AtomExtensions\Services\AhgSettingsService::get('chatbot_keyword_backend', 'auto'));
        if ('mysql' !== $backend) {
            try {
                return ChatbotKeywordSearch::search($question, $culture, $userId, self::CANDIDATES);
            } catch (\Throwable $e) {
                error_log('chatbot.keyword_index_failed: '.$e->getMessage());
                if ('elasticsearch' === $backend) {
                    return [[], []];
                }
            }
        }

        return [self::fulltextIds($question, $culture), []];
    }

    /**
     * MySQL FULLTEXT does not stem, so "photographs" misses "photograph". When
     * the plain query finds nothing, retry with each word cut to a prefix
     * (photograph*, mushroom*) in boolean mode.
     *
     * @return int[]
     */
    private static function fulltextIds(string $question, string $culture): array
    {
        try {
            $ids = self::match($question, $culture, 'NATURAL LANGUAGE MODE');
            if ([] !== $ids) {
                return $ids;
            }

            $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question), -1, PREG_SPLIT_NO_EMPTY);
            $prefixes = array_unique(array_map(
                static fn ($w) => preg_replace('/(ies|es|s)$/u', '', $w).'*',
                array_filter($words, static fn ($w) => mb_strlen($w) >= 4)
            ));

            return [] === $prefixes ? [] : self::match(implode(' ', $prefixes), $culture, 'BOOLEAN MODE');
        } catch (\Throwable $e) {
            error_log('chatbot.fulltext_failed: '.$e->getMessage());

            return [];
        }
    }

    /** @return int[] */
    private static function match(string $terms, string $culture, string $mode): array
    {
        return DB::table('information_object_i18n as ioi')
            ->where('ioi.culture', $culture)
            ->where('ioi.id', '>', 1)
            ->whereRaw("(MATCH(ioi.title) AGAINST(? IN {$mode}) OR MATCH(ioi.scope_and_content) AGAINST(? IN {$mode}))", [$terms, $terms])
            ->orderByRaw("(MATCH(ioi.title) AGAINST(? IN {$mode}) * 2 + MATCH(ioi.scope_and_content) AGAINST(? IN {$mode})) DESC", [$terms, $terms])
            ->limit(self::CANDIDATES)
            ->pluck('ioi.id')->all();
    }

    /**
     * @param int[] $ids already filtered, in rank order
     *
     * @return array<int,object>
     */
    private static function hydrate(array $ids, string $culture): array
    {
        if ([] === $ids) {
            return [];
        }

        $rows = DB::table('information_object as io')
            ->join('slug as s', 's.object_id', '=', 'io.id')
            ->leftJoin('information_object_i18n as ioi', static function ($j) use ($culture) {
                $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', $culture);
            })
            ->leftJoin('digital_object as do', static function ($j) {
                $j->on('do.object_id', '=', 'io.id')->where('do.usage_id', self::MASTER_USAGE_ID);
            })
            ->leftJoin('digital_object as dt', static function ($j) {
                $j->on('dt.parent_id', '=', 'do.id')->where('dt.usage_id', self::THUMBNAIL_USAGE_ID);
            })
            ->whereIn('io.id', $ids)
            ->get(['io.id', 'io.identifier', 'ioi.title', 'ioi.scope_and_content', 's.slug', 'dt.path as thumb_path', 'dt.name as thumb_name'])
            ->keyBy('id');

        // Creators and dates, so "who made this?" and "when?" can be answered.
        // Only the record's own creation events are read.
        $events = DB::table('event as e')
            ->leftJoin('event_i18n as ei', static function ($j) use ($culture) {
                $j->on('ei.id', '=', 'e.id')->where('ei.culture', $culture);
            })
            ->leftJoin('actor as a', 'a.id', '=', 'e.actor_id')
            ->leftJoin('actor_i18n as an', static function ($j) use ($culture) {
                $j->on('an.id', '=', 'e.actor_id')->where('an.culture', $culture);
            })
            ->leftJoin('actor_i18n as asrc', static function ($j) {
                $j->on('asrc.id', '=', 'e.actor_id')->whereColumn('asrc.culture', 'a.source_culture');
            })
            ->whereIn('e.object_id', $ids)->where('e.type_id', self::CREATION_EVENT_TYPE_ID)
            ->get(['e.object_id', 'ei.date', 'e.start_date', 'e.end_date', DB::raw('COALESCE(an.authorized_form_of_name, asrc.authorized_form_of_name) AS name')])
            ->groupBy('object_id');

        $out = [];
        foreach ($ids as $id) {
            if (!isset($rows[$id])) {
                continue;
            }
            $r = $rows[$id];
            $r->creators = $r->dates = [];
            foreach ($events[$id] ?? [] as $e) {
                if ($e->name) {
                    $r->creators[] = $e->name;
                }
                $start = substr((string) $e->start_date, 0, 4);
                $end = substr((string) $e->end_date, 0, 4);
                $d = $e->date ?: ($start && $end && $end !== $start ? $start.'-'.$end : ($start ?: $end));
                if ($d) {
                    $r->dates[] = $d;
                }
            }
            $r->creators = array_values(array_unique($r->creators));
            $r->dates = array_values(array_unique($r->dates));
            $r->thumbnail = $r->thumb_path && $r->thumb_name ? $r->thumb_path.$r->thumb_name : null;
            unset($r->thumb_path, $r->thumb_name);
            $out[] = $r;
        }

        return $out;
    }
}
