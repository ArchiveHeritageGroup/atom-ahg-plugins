<?php

namespace AhgReparative\Services;

use AhgReparative\TermScanner;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Scan, review queue and decision log for harmful-language review.
 *
 * The rule this class keeps: nothing changes a description except
 * applyRevision(), which a reviewer calls explicitly, and every write records a
 * decision (who, when, what, why).
 */
class ReparativeService
{
    /** information_object_i18n text columns that are scanned. */
    public const FIELDS = [
        'title', 'alternate_title', 'extent_and_medium', 'archival_history', 'acquisition',
        'scope_and_content', 'appraisal', 'accruals', 'arrangement', 'access_conditions',
        'reproduction_conditions', 'physical_characteristics', 'finding_aids',
        'location_of_originals', 'location_of_copies', 'related_units_of_description',
        'rules', 'sources', 'revision_history',
    ];

    public const SEVERITIES = ['low', 'medium', 'high'];

    public const AI_SETTING = 'reparative_ai_assist';

    // ---------------------------------------------------------------- terms

    public function activeTerms(?string $culture = null): array
    {
        $q = DB::table('reparative_term')->where('is_active', 1);
        if (null !== $culture) {
            $q->where('language', $culture);
        }

        return $q->get(['id', 'term', 'language'])->map(static fn ($t) => (array) $t)->all();
    }

    public function terms(): array
    {
        return DB::table('reparative_term')->orderBy('category')->orderBy('term')->get()->all();
    }

    public function term(int $id): ?object
    {
        return DB::table('reparative_term')->where('id', $id)->first();
    }

    /** Add or edit a term. Returns the id. */
    public function saveTerm(array $in, int $userId): int
    {
        $term = trim(preg_replace('/\s+/u', ' ', (string) ($in['term'] ?? '')));
        if ('' === rtrim($term, '*') || mb_strlen($term) > 255) {
            throw new \InvalidArgumentException('Enter a word or phrase (up to 255 characters).');
        }
        $severity = in_array($in['severity'] ?? '', self::SEVERITIES, true) ? $in['severity'] : 'medium';
        $language = preg_match('/^[a-z]{2,3}([_-][A-Za-z]{2,4})?$/', (string) ($in['language'] ?? '')) ? $in['language'] : 'en';
        $row = [
            'term' => $term,
            'language' => $language,
            'category' => mb_substr(trim((string) ($in['category'] ?? '')) ?: 'general', 0, 64),
            'severity' => $severity,
            'explanation' => trim((string) ($in['explanation'] ?? '')) ?: null,
            'alternatives' => trim((string) ($in['alternatives'] ?? '')) ?: null,
            'source_citation' => trim((string) ($in['source_citation'] ?? '')) ?: null,
            'updated_by' => $userId,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        return DB::connection()->transaction(function () use ($in, $row, $userId) {
            $id = (int) ($in['id'] ?? 0);
            if ($id) {
                $before = $this->term($id);
                if (!$before) {
                    throw new \InvalidArgumentException('That term no longer exists.');
                }
                DB::table('reparative_term')->where('id', $id)->update($row);
                $this->log(['action' => 'term_edit', 'term_id' => $id, 'before_text' => json_encode($before), 'after_text' => json_encode($row)], $userId);
            } else {
                $row += ['pack' => 'local', 'is_active' => 1, 'created_by' => $userId, 'created_at' => date('Y-m-d H:i:s')];
                $id = (int) DB::table('reparative_term')->insertGetId($row);
                $this->log(['action' => 'term_add', 'term_id' => $id, 'after_text' => json_encode($row)], $userId);
            }

            return $id;
        });
    }

    public function setTermActive(int $id, bool $active, int $userId): void
    {
        DB::table('reparative_term')->where('id', $id)->update(['is_active' => $active ? 1 : 0, 'updated_by' => $userId]);
        $this->log(['action' => $active ? 'term_enable' : 'term_disable', 'term_id' => $id], $userId);
    }

    // ----------------------------------------------------------------- scan

    /**
     * Scan descriptions and record matches. Never touches the descriptions.
     *
     * @param int|null $rootId scan this record and everything below it; null = all
     */
    public function scan(?int $rootId = null, ?int $userId = null, ?callable $progress = null): array
    {
        $runId = (int) DB::table('reparative_scan_run')->insertGetId([
            'scope' => $rootId ? 'subtree:'.$rootId : 'all',
            'user_id' => $userId,
            'started_at' => date('Y-m-d H:i:s'),
        ]);

        $scanner = new TermScanner();
        $termsByCulture = [];
        $records = 0;
        $found = 0;

        try {
            $q = DB::table('information_object as io')
                ->join('information_object_i18n as i', 'i.id', '=', 'io.id')
                ->where('io.id', '>', 1)
                ->select(array_merge(['io.id', 'i.culture'], array_map(static fn ($f) => 'i.'.$f, self::FIELDS)));

            if ($rootId) {
                $root = DB::table('information_object')->where('id', $rootId)->first(['lft', 'rgt']);
                if (!$root) {
                    throw new \InvalidArgumentException('No description with id '.$rootId);
                }
                $q->whereBetween('io.lft', [$root->lft, $root->rgt]);
            }

            $q->orderBy('io.id')->chunk(500, function ($rows) use ($scanner, &$termsByCulture, &$records, &$found, $runId, $progress) {
                foreach ($rows as $row) {
                    $terms = $termsByCulture[$row->culture] ??= $this->activeTerms($row->culture);
                    ++$records;
                    foreach (self::FIELDS as $field) {
                        $seen = [];
                        foreach ($terms ? $scanner->scan((string) $row->{$field}, $terms) : [] as $m) {
                            $seen[] = $this->upsertMatch((int) $row->id, $field, $row->culture, $m, $runId);
                            ++$found;
                        }
                        // A listed use that is no longer in the text (edited by
                        // hand, or a term was withdrawn) leaves the open queue.
                        DB::table('reparative_match')
                            ->where('object_id', $row->id)->where('field', $field)->where('culture', $row->culture)
                            ->whereIn('status', ['open', 'deferred'])
                            ->when([] !== $seen, static fn ($q) => $q->whereNotIn('id', $seen))
                            ->update(['status' => 'gone']);
                    }
                }
                if ($progress) {
                    $progress($records, $found);
                }
            });

            DB::table('reparative_scan_run')->where('id', $runId)->update([
                'status' => 'done', 'records_scanned' => $records, 'matches_found' => $found, 'finished_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            DB::table('reparative_scan_run')->where('id', $runId)->update([
                'status' => 'failed', 'records_scanned' => $records, 'matches_found' => $found, 'finished_at' => date('Y-m-d H:i:s'),
            ]);

            throw $e;
        }

        return ['run_id' => $runId, 'records' => $records, 'matches' => $found];
    }

    private function upsertMatch(int $objectId, string $field, string $culture, array $m, int $runId): int
    {
        $key = ['object_id' => $objectId, 'field' => $field, 'culture' => $culture, 'term_id' => $m['term_id'], 'match_offset' => $m['offset']];
        $existing = DB::table('reparative_match')->where($key)->first(['id', 'status']);
        $now = date('Y-m-d H:i:s');

        if ($existing) {
            // A decision already taken (kept, dismissed, addressed) stands;
            // only a match that had disappeared comes back to the queue.
            $update = ['matched_text' => mb_substr($m['matched'], 0, 255), 'context' => $m['context'], 'scan_run_id' => $runId, 'last_seen_at' => $now];
            if ('gone' === $existing->status) {
                $update['status'] = 'open';
            }
            DB::table('reparative_match')->where('id', $existing->id)->update($update);

            return (int) $existing->id;
        }

        return (int) DB::table('reparative_match')->insertGetId($key + [
            'matched_text' => mb_substr($m['matched'], 0, 255), 'context' => $m['context'],
            'status' => 'open', 'scan_run_id' => $runId, 'first_seen_at' => $now, 'last_seen_at' => $now,
        ]);
    }

    // ---------------------------------------------------------------- queue

    /**
     * One page of the queue. Callers filter the result by record access.
     */
    public function queue(array $filters, int $limit = 50, int $offset = 0): array
    {
        $q = DB::table('reparative_match as m')
            ->join('reparative_term as t', 't.id', '=', 'm.term_id')
            ->leftJoin('information_object_i18n as i', static function ($j) {
                // BINARY: core tables and this plugin's may differ in collation.
                $j->on('i.id', '=', 'm.object_id')->whereRaw('i.culture = BINARY m.culture');
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'm.object_id')
            ->where('m.status', $filters['status'] ?? 'open');

        if (!empty($filters['severity']) && in_array($filters['severity'], self::SEVERITIES, true)) {
            $q->where('t.severity', $filters['severity']);
        }
        if (!empty($filters['category'])) {
            $q->where('t.category', $filters['category']);
        }

        $total = (clone $q)->count();
        $rows = $q->orderByRaw("FIELD(t.severity, 'high', 'medium', 'low')")->orderBy('m.object_id')->orderBy('m.id')
            ->offset($offset)->limit($limit)
            ->get(['m.*', 't.term', 't.category', 't.severity', 'i.title', 's.slug'])->all();

        return ['total' => $total, 'rows' => $rows];
    }

    public function categories(): array
    {
        return DB::table('reparative_term')->distinct()->orderBy('category')->pluck('category')->all();
    }

    public function match(int $id): ?object
    {
        return DB::table('reparative_match as m')
            ->join('reparative_term as t', 't.id', '=', 'm.term_id')
            ->where('m.id', $id)
            ->first(['m.*', 't.term', 't.category', 't.severity', 't.explanation', 't.alternatives', 't.source_citation', 't.pack']);
    }

    /** All matches on one field, for showing them together. */
    public function fieldMatches(int $objectId, string $field, string $culture): array
    {
        return DB::table('reparative_match as m')
            ->join('reparative_term as t', 't.id', '=', 'm.term_id')
            ->where(['m.object_id' => $objectId, 'm.field' => $field, 'm.culture' => $culture])
            ->orderBy('m.match_offset')
            ->get(['m.*', 't.term', 't.severity'])->all();
    }

    public function currentText(int $objectId, string $field, string $culture): ?string
    {
        if (!in_array($field, self::FIELDS, true)) {
            return null;
        }

        return DB::table('information_object_i18n')->where('id', $objectId)->where('culture', $culture)->value($field);
    }

    public function review(int $objectId, string $field, string $culture): ?object
    {
        return DB::table('reparative_review')->where(['object_id' => $objectId, 'field' => $field, 'culture' => $culture])->first();
    }

    public function decisions(int $objectId): array
    {
        return DB::table('reparative_decision as d')
            ->leftJoin('user as u', 'u.id', '=', 'd.user_id')
            ->where('d.object_id', $objectId)
            ->orderByDesc('d.id')
            ->get(['d.*', 'u.username'])->all();
    }

    // ------------------------------------------------------------ decisions

    /**
     * Record a reviewer's decision on a match.
     *
     * $action: note, revise, keep, defer, dismiss, reopen. 'keep' and 'dismiss'
     * need a reason. 'note' and 'revise' write to the field's review row, which
     * holds the original text from the first decision on; neither changes the
     * description.
     */
    public function decide(int $matchId, string $action, array $in, int $userId): void
    {
        $match = $this->match($matchId);
        if (!$match) {
            throw new \InvalidArgumentException('That match no longer exists.');
        }
        $reason = trim((string) ($in['reason'] ?? ''));

        $status = [
            'note' => 'addressed', 'revise' => 'addressed', 'keep' => 'kept',
            'defer' => 'deferred', 'dismiss' => 'dismissed', 'reopen' => 'open',
        ][$action] ?? null;
        if (null === $status) {
            throw new \InvalidArgumentException('Unknown decision.');
        }
        if (in_array($action, ['keep', 'dismiss'], true) && '' === $reason) {
            throw new \InvalidArgumentException('Give a reason for this decision.');
        }

        DB::connection()->transaction(function () use ($match, $action, $in, $reason, $status, $userId) {
            $before = null;
            $after = null;

            if ('note' === $action || 'revise' === $action) {
                $review = $this->ensureReview($match->object_id, $match->field, $match->culture);
                if ('note' === $action) {
                    $after = trim((string) ($in['content_note'] ?? ''));
                    if ('' === $after) {
                        throw new \InvalidArgumentException('Enter the note.');
                    }
                    $before = $review->content_note;
                    DB::table('reparative_review')->where('id', $review->id)->update([
                        'content_note' => $after, 'note_public' => empty($in['note_public']) ? 0 : 1,
                    ]);
                } else {
                    $after = (string) ($in['revised_text'] ?? '');
                    if ('' === trim($after)) {
                        throw new \InvalidArgumentException('Enter the revised text.');
                    }
                    $before = $review->revised_text ?? $review->original_text;
                    DB::table('reparative_review')->where('id', $review->id)->update(['revised_text' => $after]);
                }
            }

            DB::table('reparative_match')->where('id', $match->id)->update(['status' => $status]);
            $this->log([
                'object_id' => $match->object_id, 'field' => $match->field, 'culture' => $match->culture,
                'match_id' => $match->id, 'term_id' => $match->term_id, 'action' => $action,
                'reason' => '' === $reason ? null : $reason, 'before_text' => $before, 'after_text' => $after,
            ], $userId);
        });
    }

    /**
     * Write the reviewer's revision into the description. The only method that
     * changes a record, and only on an explicit request.
     *
     * $writer does the save (the action passes one that goes through AtoM's own
     * model, so the search index and nested set stay right). The original text
     * stays in reparative_review.original_text and in the decision log.
     */
    public function applyRevision(int $objectId, string $field, string $culture, string $reason, int $userId, callable $writer): void
    {
        $review = $this->review($objectId, $field, $culture);
        if (!$review || null === $review->revised_text || '' === trim($review->revised_text)) {
            throw new \InvalidArgumentException('There is no revision to apply.');
        }
        if ('' === trim($reason)) {
            throw new \InvalidArgumentException('Give a reason for changing the description.');
        }
        $current = $this->currentText($objectId, $field, $culture);

        $writer($objectId, $field, $culture, $review->revised_text);

        DB::table('reparative_review')->where('id', $review->id)->update(['applied_at' => date('Y-m-d H:i:s'), 'applied_by' => $userId]);
        DB::table('reparative_match')->where(['object_id' => $objectId, 'field' => $field, 'culture' => $culture])
            ->whereIn('status', ['open', 'deferred'])->update(['status' => 'addressed']);
        $this->log([
            'object_id' => $objectId, 'field' => $field, 'culture' => $culture, 'action' => 'apply',
            'reason' => trim($reason), 'before_text' => $current, 'after_text' => $review->revised_text,
        ], $userId);
    }

    /** Record an AI suggestion: stored for the reviewer, never applied. */
    public function logSuggestion(object $match, string $suggestion, string $model, int $userId): void
    {
        $this->log([
            'object_id' => $match->object_id, 'field' => $match->field, 'culture' => $match->culture,
            'match_id' => $match->id, 'term_id' => $match->term_id, 'action' => 'ai_suggest',
            'reason' => 'Suggested by model '.$model.' through the AI gateway; not applied',
            'after_text' => $suggestion,
        ], $userId);
    }

    public function aiEnabled(): bool
    {
        return class_exists('\AtomExtensions\Services\AhgSettingsService')
            && '1' === (string) \AtomExtensions\Services\AhgSettingsService::get(self::AI_SETTING, '0');
    }

    public function setAiEnabled(bool $on, int $userId): void
    {
        \AtomExtensions\Services\AhgSettingsService::set(self::AI_SETTING, $on ? '1' : '0', 'reparative');
        $this->log(['action' => 'setting', 'reason' => 'AI suggestions '.($on ? 'switched on' : 'switched off')], $userId);
    }

    /** The review row, created with a snapshot of the current text. */
    private function ensureReview(int $objectId, string $field, string $culture): object
    {
        $review = $this->review($objectId, $field, $culture);
        if ($review) {
            return $review;
        }
        DB::table('reparative_review')->insert([
            'object_id' => $objectId, 'field' => $field, 'culture' => $culture,
            'original_text' => $this->currentText($objectId, $field, $culture),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->review($objectId, $field, $culture);
    }

    private function log(array $row, ?int $userId): void
    {
        DB::table('reparative_decision')->insert($row + ['user_id' => $userId, 'created_at' => date('Y-m-d H:i:s')]);
    }

    /** Public context notes for a description page. */
    public function publicNotes(int $objectId): array
    {
        return DB::table('reparative_review')
            ->where('object_id', $objectId)->where('note_public', 1)->whereNotNull('content_note')
            ->pluck('content_note')->all();
    }
}
