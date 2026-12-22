<?php

use Illuminate\Database\Capsule\Manager as DB;

/**
 * The 3D walkthrough's visitor side (catalogue#323), ported from Heratio
 * (#1149 recommendations, #1150 presence, #1165 wall notes, #1168 voice,
 * #1173 visit events, #1185 docent): everything the page's controls call.
 *
 * AI answers only concern published records placed in an exhibition space, are
 * made between 06:00 and 18:00 SAST through the AI gateway, never for a record
 * excluded from AI, and are cached on disk so repeat questions cost nothing.
 */
class WalkthroughVisitorService
{
    private const STALE_SECONDS = 12;     // a peer not heard from for this long is not shown
    private const DROP_SECONDS = 120;     // presence rows older than this are deleted
    private const PUBLISHED = 160;        // QubitTerm::PUBLICATION_STATUS_PUBLISHED_ID
    private const STATUS_TYPE = 158;      // QubitTerm::STATUS_TYPE_PUBLICATION_ID

    public static function building(object $space): string
    {
        return (string) ($space->building_id ?: $space->slug);
    }

    private static function hasTable(string $t): bool
    {
        static $k = [];

        return $k[$t] ??= (function () use ($t) {
            try {
                return DB::schema()->hasTable($t);
            } catch (\Throwable $e) {
                return false;
            }
        })();
    }

    // ---- shared visits (#1150) ----------------------------------------------

    public function presenceBeat(object $space, array $in, bool $mayDocent): array
    {
        $token = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['token'] ?? '')), 0, 64);
        if ('' === $token || !self::hasTable('ahg_exhibition_presence')) {
            return ['peers' => [], 'tour' => null];
        }
        $b = self::building($space);
        $now = date('Y-m-d H:i:s');
        $role = ($mayDocent && 'docent' === ($in['role'] ?? '')) ? 'docent' : 'visitor';
        $num = static fn ($k) => (isset($in[$k]) && is_numeric($in[$k])) ? (float) $in[$k] : null;
        $row = [
            'display_name' => mb_substr(trim(strip_tags((string) ($in['name'] ?? ''))), 0, 120) ?: 'Visitor',
            'role' => $role,
            // Hex only: the page sends hsl(...), longer than the column; avatars take their colour from the token anyway.
            'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($in['color'] ?? '')) ? (string) $in['color'] : null,
            'room_id' => (isset($in['room_id']) && is_numeric($in['room_id'])) ? (int) $in['room_id'] : null,
            'pos_x' => $num('x'), 'pos_y' => $num('y'), 'pos_z' => $num('z'), 'yaw' => $num('yaw'),
            'tour_active' => 0, 'focus_object_id' => null, 'docent_msg' => null,
            'last_seen' => $now,
        ];
        if ('docent' === $role) { // only staff may lead a tour
            $row['tour_active'] = empty($in['tour_active']) ? 0 : 1;
            $row['focus_object_id'] = empty($in['focus_object_id']) ? null : (int) $in['focus_object_id'];
            $row['docent_msg'] = mb_substr(trim(strip_tags((string) ($in['docent_msg'] ?? ''))), 0, 280) ?: null;
        }
        DB::table('ahg_exhibition_presence')->upsert(
            [array_merge(['building_id' => $b, 'session_token' => $token], $row)],
            ['building_id', 'session_token'],
            array_keys($row)
        );
        if (0 === random_int(0, 19)) { // ponytail: tidy on one beat in twenty; a cron if traffic ever needs it
            DB::table('ahg_exhibition_presence')->where('last_seen', '<', date('Y-m-d H:i:s', time() - self::DROP_SECONDS))->delete();
        }

        $since = date('Y-m-d H:i:s', time() - self::STALE_SECONDS);
        $peers = DB::table('ahg_exhibition_presence')->where('building_id', $b)
            ->where('session_token', '!=', $token)->where('last_seen', '>=', $since)->limit(50)
            ->get(['session_token', 'display_name', 'role', 'color', 'room_id', 'pos_x', 'pos_y', 'pos_z', 'yaw']);
        $d = DB::table('ahg_exhibition_presence')->where('building_id', $b)->where('role', 'docent')
            ->where('tour_active', 1)->where('last_seen', '>=', $since)->orderByDesc('last_seen')->first();

        return [
            'peers' => $peers->map(static fn ($p) => [
                'token' => $p->session_token, 'name' => $p->display_name, 'role' => $p->role, 'color' => $p->color,
                'room_id' => $p->room_id, 'x' => $p->pos_x, 'y' => $p->pos_y, 'z' => $p->pos_z, 'yaw' => $p->yaw,
            ])->all(),
            'tour' => $d ? [
                'docent_token' => $d->session_token, 'docent_name' => $d->display_name, 'room_id' => $d->room_id,
                'x' => $d->pos_x, 'y' => $d->pos_y, 'z' => $d->pos_z, 'yaw' => $d->yaw,
                'focus_object_id' => $d->focus_object_id, 'msg' => $d->docent_msg,
            ] : null,
        ];
    }

    public function presenceLeave(object $space, string $token): void
    {
        if (self::hasTable('ahg_exhibition_presence')) {
            DB::table('ahg_exhibition_presence')->where('building_id', self::building($space))
                ->where('session_token', substr($token, 0, 64))->delete();
        }
    }

    /** One object view, for the visitor statistics (#1173). Anonymous token only. */
    public function visitEvent(object $space, array $in): void
    {
        $token = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['token'] ?? '')), 0, 64);
        $type = (string) ($in['type'] ?? 'object');
        if ('' === $token || !in_array($type, ['object', 'tour', 'door'], true) || !self::hasTable('ahg_exhibition_visit_event')) {
            return;
        }
        DB::table('ahg_exhibition_visit_event')->insert([
            'building_id' => self::building($space), 'session_token' => $token, 'type' => $type,
            'room_id' => (isset($in['room_id']) && is_numeric($in['room_id'])) ? (int) $in['room_id'] : null,
            'object_id' => (isset($in['object_id']) && is_numeric($in['object_id'])) ? (int) $in['object_id'] : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // ---- wall notes (#1165) -------------------------------------------------

    public function annotations(object $space): array
    {
        if (!self::hasTable('ahg_exhibition_annotation')) {
            return [];
        }

        return DB::table('ahg_exhibition_annotation')->where('building_id', self::building($space))->orderBy('id')->limit(500)->get()
            ->map(static fn ($r) => [
                'id' => (int) $r->id, 'room_id' => null !== $r->room_id ? (int) $r->room_id : null,
                'x' => (float) $r->pos_x, 'y' => (float) $r->pos_y, 'z' => (float) $r->pos_z,
                'text' => $r->text, 'color' => $r->color, 'author' => $r->author,
                'yaw' => null !== $r->yaw ? (float) $r->yaw : null,
            ])->all();
    }

    public function addAnnotation(object $space, array $in, int $userId): ?array
    {
        $text = mb_substr(trim(strip_tags((string) ($in['text'] ?? ''))), 0, 160);
        if ('' === $text || !self::hasTable('ahg_exhibition_annotation')) {
            return null;
        }
        $row = [
            'building_id' => self::building($space),
            'room_id' => (isset($in['room_id']) && is_numeric($in['room_id'])) ? (int) $in['room_id'] : null,
            'pos_x' => (float) ($in['x'] ?? 0), 'pos_y' => (float) ($in['y'] ?? 1.6), 'pos_z' => (float) ($in['z'] ?? 0),
            'yaw' => (isset($in['yaw']) && is_numeric($in['yaw'])) ? (float) $in['yaw'] : null,
            'text' => $text,
            'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($in['color'] ?? '')) ? (string) $in['color'] : null,
            'author' => mb_substr(trim(strip_tags((string) ($in['author'] ?? ''))), 0, 40) ?: null,
            'user_id' => $userId ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $id = (int) DB::table('ahg_exhibition_annotation')->insertGetId($row);

        return ['id' => $id, 'room_id' => $row['room_id'], 'x' => $row['pos_x'], 'y' => $row['pos_y'], 'z' => $row['pos_z'],
            'text' => $text, 'color' => $row['color'], 'author' => $row['author'], 'yaw' => $row['yaw']];
    }

    /** Delete a note: its writer, or staff ($any). Returns whether a row went. */
    public function deleteAnnotation(object $space, int $id, int $userId, bool $any): bool
    {
        if (!self::hasTable('ahg_exhibition_annotation')) {
            return false;
        }
        $q = DB::table('ahg_exhibition_annotation')->where('building_id', self::building($space))->where('id', $id);
        if (!$any) {
            $q->where('user_id', $userId);
        }

        return $q->delete() > 0;
    }

    // ---- related objects (#1149) --------------------------------------------

    /** Other objects in the building whose titles share words with this one's (Heratio's title-word match). */
    public function recommendations(object $space, int $ioId, int $limit = 4): array
    {
        $ids = empty($space->building_id) ? [(int) $space->id]
            : DB::table('ahg_exhibition_space')->where('building_id', $space->building_id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $rows = DB::table('ahg_exhibition_placement as ep')
            ->join('ahg_exhibition_space as s', 's.id', '=', 'ep.exhibition_space_id')
            ->leftJoin('information_object_i18n as i', function ($j) {
                $j->on('i.id', '=', 'ep.information_object_id')->where('i.culture', '=', 'en');
            })
            ->whereIn('ep.exhibition_space_id', $ids)->whereNotNull('ep.information_object_id')
            ->get(['ep.id as placement_id', 'ep.information_object_id as io_id', 'i.title', 's.name as room_name'])->all();
        $visible = $this->publishedIds(array_map(static fn ($r) => (int) $r->io_id, $rows));
        $target = null;
        foreach ($rows as $r) {
            if ((int) $r->io_id === $ioId) {
                $target = $r;
            }
        }
        if (!$target || !isset($visible[$ioId])) {
            return [];
        }
        $tt = self::words((string) $target->title);
        $scored = [];
        foreach ($rows as $r) {
            $id = (int) $r->io_id;
            if ($id === $ioId || !isset($visible[$id]) || isset($scored[$id])) {
                continue;
            }
            $ct = self::words((string) $r->title);
            $common = array_values(array_intersect($tt, $ct));
            $union = count(array_unique(array_merge($tt, $ct)));
            if ($common && $union) {
                $scored[$id] = ['placement_id' => (int) $r->placement_id, 'io_id' => $id, 'title' => (string) $r->title,
                    'room_name' => (string) $r->room_name, 'reason' => 'Shares: ' . implode(', ', array_slice($common, 0, 4)),
                    'ai' => false, '_s' => count($common) / $union];
            }
        }
        uasort($scored, static fn ($a, $b) => $b['_s'] <=> $a['_s']);

        return array_map(static function ($r) {
            unset($r['_s']);

            return $r;
        }, array_values(array_slice($scored, 0, $limit)));
    }

    private static function words(string $title): array
    {
        static $stop = ['the', 'and', 'for', 'with', 'from', 'of', 'a', 'an', 'in', 'on', 'to', 'at', 'by', 'or', 'van', 'die', 'en', 'het', 'de'];
        $w = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($w, static fn ($x) => mb_strlen($x) > 2 && !in_array($x, $stop, true))));
    }

    // ---- AI docent (#1185) and voice (#1168) --------------------------------

    /** Published records among $ids, as a set. */
    public function publishedIds(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        return array_flip(DB::table('status')->whereIn('object_id', array_unique($ids))
            ->where('type_id', self::STATUS_TYPE)->where('status_id', self::PUBLISHED)->pluck('object_id')->map(fn ($v) => (int) $v)->all());
    }

    /** null when the record may be described, else the reason it may not. */
    public function aiRefusal(int $ioId): ?string
    {
        if (!self::gpuHours()) {
            return 'AI answers are available between 06:00 and 18:00.';
        }
        if (!isset($this->publishedIds([$ioId])[$ioId]) || !DB::table('ahg_exhibition_placement')->where('information_object_id', $ioId)->exists()) {
            return 'unavailable';
        }
        if (class_exists('\AtomFramework\Services\AI\AiExclusionService') && \AtomFramework\Services\AI\AiExclusionService::isExcluded($ioId)) {
            return 'This record is excluded from AI.';
        }

        return null;
    }

    public function describe(int $ioId, bool $fresh = false): ?string
    {
        $r = $this->record($ioId);
        if (!$r) {
            return null;
        }
        $prompt = 'You are a museum docent speaking to a visitor standing in front of an exhibit. '
            . 'In 2 to 3 vivid sentences, describe this item: "' . $r['title'] . '".'
            . ($r['parent'] ? ' It is part of the collection "' . $r['parent'] . '".' : '')
            . ' Do not invent specific dates, names or provenance you cannot infer from the title; '
            . 'speak generally about what such an item is and why it is worth looking at. Plain prose, no preamble, no markdown.';

        return $this->cached('desc', $ioId, '', $prompt, 180, $fresh);
    }

    public function ask(int $ioId, string $question): ?string
    {
        $q = mb_substr(trim($question), 0, 300);
        $r = $this->record($ioId);
        if ('' === $q || !$r) {
            return null;
        }
        $rec = array_filter(['Title: ' . $r['title'], $r['identifier'] ? 'Reference code: ' . $r['identifier'] : null,
            $r['parent'] ? 'Part of the collection: ' . $r['parent'] : null, $r['scope'] ? 'Description: ' . $r['scope'] : null]);
        $prompt = 'You are a knowledgeable, warm museum docent talking with a visitor standing in front of an exhibit. '
            . "Answer the visitor's question using ONLY the catalogue record below. "
            . 'If the record does not contain the answer, say briefly that the record does not say, then add one general, non-fabricated sentence about what such an item is. '
            . 'Never invent specific dates, names, places or provenance that are not in the record. '
            . "Reply in 2 to 4 sentences of plain spoken prose - no markdown, no preamble, no bullet points.\n\n"
            . "CATALOGUE RECORD:\n" . implode("\n", $rec) . "\n\nVISITOR QUESTION: " . $q;

        return $this->cached('ask', $ioId, mb_strtolower($q), $prompt, 240);
    }

    /** Neural speech for $text through the gateway, cached on disk; null = use the browser's voice. */
    public function speech(string $text): ?string
    {
        $text = mb_substr(trim(strip_tags($text)), 0, 2000);
        if ('' === $text || !self::gpuHours() || !method_exists('\AtomFramework\Services\AI\AiGatewayClient', 'tts')) {
            return null;
        }
        $file = self::cacheDir() . '/tts-' . md5($text) . '.wav';
        if (is_file($file) && filesize($file) > 44) {
            return (string) file_get_contents($file);
        }
        $audio = \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->tts($text);
        if (null !== $audio) {
            @file_put_contents($file, $audio);
        }

        return $audio;
    }

    private function record(int $ioId): ?array
    {
        $io = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i', function ($j) {
                $j->on('i.id', '=', 'io.id')->where('i.culture', '=', 'en');
            })->where('io.id', $ioId)->first(['io.identifier', 'io.parent_id', 'i.title', 'i.scope_and_content']);
        if (!$io) {
            return null;
        }
        $parent = isset($this->publishedIds([(int) $io->parent_id])[(int) $io->parent_id])
            ? DB::table('information_object_i18n')->where('id', $io->parent_id)->where('culture', 'en')->value('title') : null;

        return ['title' => (string) ($io->title ?: ($io->identifier ?: 'object #' . $ioId)), 'identifier' => (string) $io->identifier,
            'parent' => $parent ? (string) $parent : null, 'scope' => trim(mb_substr(strip_tags((string) $io->scope_and_content), 0, 3000))];
    }

    private function cached(string $kind, int $ioId, string $key, string $prompt, int $tokens, bool $fresh = false): ?string
    {
        $file = self::cacheDir() . '/' . $kind . '-' . $ioId . '-' . md5($key) . '.txt';
        if (!$fresh && is_file($file) && filemtime($file) > time() - 30 * 86400) {
            return (string) file_get_contents($file);
        }
        try {
            $res = \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->generate($prompt, null, ['max_tokens' => $tokens, 'temperature' => 0.5, 'timeout' => 60]);
        } catch (\Throwable $e) {
            return null;
        }
        $text = trim((string) ($res['text'] ?? ''));
        if (empty($res['success']) || '' === $text) {
            return null;
        }
        @file_put_contents($file, $text);

        return $text;
    }

    private static function cacheDir(): string
    {
        $d = rtrim((string) \sfConfig::get('sf_cache_dir', sys_get_temp_dir()), '/') . '/exhibition-ai';
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }

        return $d;
    }

    /** The AHG GPUs run 06:00-18:00 SAST only (host policy). ponytail: fixed window; a setting if a site needs another. */
    public static function gpuHours(): bool
    {
        $h = (int) (new \DateTime('now', new \DateTimeZone('Africa/Johannesburg')))->format('G');

        return $h >= 6 && $h < 18;
    }
}
