<?php

namespace AhgRicLens\Lens;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Lenses, their numbered revisions, their runs and the results of those runs,
 * in the plugin's own tables (ric_lens*). Nothing here touches a description,
 * an authority record, a term or any other catalogue table.
 *
 * Who may do what:
 *  - a lens is private to its keeper, shared with everyone signed in (staff),
 *    or public. Sharing shares the title and the rules, never a record: each
 *    reader runs it under their own read rights.
 *  - its keeper may revise, share or delete it; once shared, so may anyone who
 *    may publish descriptions, so it does not hang on one account.
 *  - making a lens public needs the right to publish descriptions.
 *  - a result belongs to who ran it; a visitor's run of a public lens belongs
 *    to the public. Either is checked again each time it is shown.
 */
class LensStore
{
    public const VISIBILITIES = ['private', 'staff', 'public'];

    /** A visitor's result is shown again for this long instead of a new run, and only the last few are kept. */
    private const PUBLIC_REUSE_SECONDS = 300;

    private const PUBLIC_KEEP = 20;

    public function __construct(private string $base)
    {
    }

    public function lensIri(string $uuid): string
    {
        return $this->base.'/ricLens/'.$uuid;
    }

    public function resultIri(string $uuid): string
    {
        return $this->base.'/ricLens/result/'.$uuid;
    }

    // ------------------------------------------------------------------ lenses

    public function create(LensDefinition $definition, int $ownerId): string
    {
        $uuid = self::uuid();
        $now = date('Y-m-d H:i:s');
        DB::connection()->transaction(function () use ($definition, $ownerId, $uuid, $now) {
            $id = DB::table('ric_lens')->insertGetId(['uuid' => $uuid, 'owner_id' => $ownerId, 'visibility' => 'private', 'current_revision' => 1,
                'title' => $definition->data['title'], 'created_at' => $now, 'updated_at' => $now]);
            DB::table('ric_lens_revision')->insert(['lens_id' => $id, 'revision' => 1, 'definition' => json_encode($definition->data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'created_by' => $ownerId, 'created_at' => $now]);
        });

        return $uuid;
    }

    /**
     * A new revision, made from the one the editor opened. If someone revised
     * the lens since, this one is refused, so nobody's change is lost.
     */
    public function revise(object $lens, int $baseRevision, LensDefinition $definition, int $userId): int
    {
        $now = date('Y-m-d H:i:s');

        return DB::connection()->transaction(function () use ($lens, $baseRevision, $definition, $userId, $now) {
            $moved = DB::table('ric_lens')->where('id', $lens->id)->where('current_revision', $baseRevision)
                ->update(['current_revision' => $baseRevision + 1, 'title' => $definition->data['title'], 'updated_at' => $now]);
            if (1 !== $moved) {
                throw new LensError(LensError::CONFLICT, 'Someone revised this lens while you had it open. Open it again and make your change there.');
            }
            DB::table('ric_lens_revision')->insert(['lens_id' => $lens->id, 'revision' => $baseRevision + 1,
                'definition' => json_encode($definition->data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'created_by' => $userId, 'created_at' => $now]);

            return $baseRevision + 1;
        });
    }

    public function find(string $uuid): ?object
    {
        if (1 !== preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid)) {
            return null;
        }

        return DB::table('ric_lens')->where('uuid', $uuid)->first();
    }

    public function definition(object $lens, ?int $revision = null): LensDefinition
    {
        $row = DB::table('ric_lens_revision')->where('lens_id', $lens->id)->where('revision', $revision ?? $lens->current_revision)->first();
        if (null === $row) {
            throw new LensError(LensError::NOT_AVAILABLE, 'There is no such revision.');
        }

        return LensDefinition::kept(json_decode($row->definition, true));
    }

    /** @return list<object> */
    public function revisions(object $lens): array
    {
        return DB::table('ric_lens_revision')->where('lens_id', $lens->id)->orderByDesc('revision')->get(['revision', 'created_by', 'created_at'])->all();
    }

    /**
     * The lenses this reader may open: their own, those shared with everyone
     * signed in, and the public ones.
     *
     * @return list<object>
     */
    public function visible(?int $userId, bool $authenticated): array
    {
        return DB::table('ric_lens')
            ->where(function ($q) use ($userId, $authenticated) {
                $q->where('visibility', 'public');
                if ($authenticated) {
                    $q->orWhere('visibility', 'staff');
                }
                if ($userId) {
                    $q->orWhere('owner_id', $userId);
                }
            })
            ->orderBy('title')->orderBy('id')->limit(500)->get()->all();
    }

    public static function canView(object $lens, ?int $userId, bool $authenticated): bool
    {
        return 'public' === $lens->visibility || ($authenticated && 'staff' === $lens->visibility) || (null !== $userId && (int) $lens->owner_id === $userId);
    }

    public static function canEdit(object $lens, ?int $userId, bool $mayPublish): bool
    {
        // Editors and administrators only (decided 24 Dec 2026): an owner who is neither can no longer change a lens.
        return null !== $userId && $mayPublish && ((int) $lens->owner_id === $userId || 'private' !== $lens->visibility);
    }

    public function share(object $lens, string $visibility, bool $mayPublish): void
    {
        if (!in_array($visibility, self::VISIBILITIES, true)) {
            throw new LensError(LensError::INVALID, 'There is no such way to share a lens.');
        }
        if ('public' === $visibility && !$mayPublish) {
            throw new LensError(LensError::NOT_AVAILABLE, 'Offering a lens to the public needs the right to publish descriptions.');
        }
        DB::table('ric_lens')->where('id', $lens->id)->update(['visibility' => $visibility, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    /** The lens with its revisions, runs and results. Nothing else is touched. */
    public function delete(object $lens): void
    {
        DB::connection()->transaction(function () use ($lens) {
            $runs = DB::table('ric_lens_execution')->where('lens_id', $lens->id)->pluck('id')->all();
            foreach (array_chunk($runs, 500) as $some) {
                DB::table('ric_lens_result')->whereIn('execution_id', $some)->delete();
            }
            DB::table('ric_lens_execution')->where('lens_id', $lens->id)->delete();
            DB::table('ric_lens_revision')->where('lens_id', $lens->id)->delete();
            DB::table('ric_lens')->where('id', $lens->id)->delete();
        });
    }

    // ------------------------------------------------------------------ runs

    /**
     * Run the lens's current revision as this reader and keep the result. A
     * visitor's run of a public lens is shown again for five minutes rather
     * than run again.
     */
    public function execute(object $lens, LensCatalogue $catalogue, LensAccess $access): string
    {
        $definition = $this->definition($lens);
        $scope = $access->isVisitor() ? 'public' : 'user';
        if ('public' === $scope) {
            $recent = DB::table('ric_lens_execution')->where('lens_id', $lens->id)->where('revision', $lens->current_revision)
                ->where('scope', 'public')->whereIn('status', ['succeeded', 'partial'])
                ->where('started_at', '>=', date('Y-m-d H:i:s', time() - self::PUBLIC_REUSE_SECONDS))->orderByDesc('id')->value('uuid');
            if ($recent) {
                return $recent;
            }
        }

        $limits = $definition->limits($access->isVisitor());
        $uuid = self::uuid();
        $started = date('Y-m-d H:i:s');
        $executionId = DB::table('ric_lens_execution')->insertGetId(['uuid' => $uuid, 'lens_id' => $lens->id, 'revision' => $lens->current_revision,
            'user_id' => $access->userId(), 'scope' => $scope, 'status' => 'running', 'limits_json' => json_encode($limits), 'started_at' => $started]);

        try {
            $run = (new LensTraversal($catalogue, $access, $limits))->run($definition);
            $built = LensManifest::build($run, $catalogue, $this->lensIri($lens->uuid), (int) $lens->current_revision, $this->base.'/ricLens/execution/'.$uuid,
                $this->resultIri($uuid), $scope, $limits, gmdate('Y-m-d\TH:i:s\Z', strtotime($started)));
            $manifest = $built['manifest'];
            DB::table('ric_lens_result')->insert(['execution_id' => $executionId, 'manifest' => LensManifest::canonical($manifest),
                'entity_keys' => json_encode($built['keys'], JSON_UNESCAPED_SLASHES), 'checksum' => LensManifest::checksum($manifest),
                'selected_count' => count($manifest['selected']), 'context_count' => count($manifest['contextOnly']), 'assertion_count' => count($manifest['assertions']),
                'created_at' => date('Y-m-d H:i:s')]);
            DB::table('ric_lens_execution')->where('id', $executionId)->update(['status' => null === $run->stopped ? 'succeeded' : 'partial',
                'stopped_by' => $run->stopped, 'finished_at' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            error_log('ricLens.run_failed: '.$e->getMessage());
            DB::table('ric_lens_execution')->where('id', $executionId)->update(['status' => 'failed', 'error_code' => 'RUN_FAILED', 'finished_at' => date('Y-m-d H:i:s')]);

            throw new LensError('RUN_FAILED', 'The lens could not be run. Try fewer steps or fewer relations.');
        }
        if ('public' === $scope) {
            $this->prunePublic((int) $lens->id);
        }

        return $uuid;
    }

    public function execution(string $uuid): ?object
    {
        if (1 !== preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid)) {
            return null;
        }

        return DB::table('ric_lens_execution as e')->leftJoin('ric_lens_result as r', 'r.execution_id', '=', 'e.id')
            ->where('e.uuid', $uuid)->first(['e.*', 'r.manifest', 'r.entity_keys', 'r.checksum', 'r.selected_count', 'r.context_count', 'r.assertion_count']);
    }

    /**
     * The runs of this lens the reader may open: their own, and the public's
     * where the lens is public.
     *
     * @return list<object>
     */
    public function runs(object $lens, ?int $userId): array
    {
        return DB::table('ric_lens_execution as e')->leftJoin('ric_lens_result as r', 'r.execution_id', '=', 'e.id')
            ->where('e.lens_id', $lens->id)
            ->where(function ($q) use ($lens, $userId) {
                $q->whereRaw('1 = 0');
                if (null !== $userId) {
                    $q->orWhere(fn ($u) => $u->where('e.scope', 'user')->where('e.user_id', $userId));
                }
                if ('public' === $lens->visibility) {
                    $q->orWhere('e.scope', 'public');
                }
            })
            ->orderByDesc('e.id')->limit(50)->get(['e.uuid', 'e.revision', 'e.scope', 'e.status', 'e.stopped_by', 'e.started_at'])->all();
    }

    /** May this reader open this run's result at all (before its contents are checked)? */
    public static function mayOpenRun(object $execution, object $lens, ?int $userId, bool $authenticated): bool
    {
        if ('public' === $execution->scope) {
            return 'public' === $lens->visibility;
        }

        return null !== $userId && (int) $execution->user_id === $userId && self::canView($lens, $userId, $authenticated);
    }

    private function prunePublic(int $lensId): void
    {
        $old = DB::table('ric_lens_execution')->where('lens_id', $lensId)->where('scope', 'public')->orderByDesc('id')->offset(self::PUBLIC_KEEP)->limit(1000)->pluck('id')->all();
        if ([] !== $old) {
            DB::table('ric_lens_result')->whereIn('execution_id', $old)->delete();
            DB::table('ric_lens_execution')->whereIn('id', $old)->delete();
        }
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
