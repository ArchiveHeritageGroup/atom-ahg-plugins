<?php

namespace AtomExtensions\Label;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Label templates + record resolution for batch label printing.
 * Pure DB/PHP; no AI.
 */
class LabelService
{
    public const PAGE_SIZES = ['A4', 'Letter'];
    public const BARCODE_SOURCES = ['identifier', 'accession', 'call_number', 'isbn', 'item_barcode'];

    // ---- template CRUD ----------------------------------------------------

    public function listTemplates(): array
    {
        return DB::table('label_template')->orderByDesc('is_default')->orderBy('name')->get()->all();
    }

    public function getTemplate(int $id): ?object
    {
        return DB::table('label_template')->where('id', $id)->first();
    }

    public function getDefault(): ?object
    {
        return DB::table('label_template')->orderByDesc('is_default')->orderBy('id')->first();
    }

    public function saveTemplate(array $d, ?int $id = null): int
    {
        $row = [
            'name' => trim((string) ($d['name'] ?? '')) ?: 'Untitled template',
            'page_size' => in_array($d['page_size'] ?? '', self::PAGE_SIZES, true) ? $d['page_size'] : 'A4',
            'columns' => max(1, min(10, (int) ($d['columns'] ?? 3))),
            'rows' => max(1, min(20, (int) ($d['rows'] ?? 8))),
            'label_width_mm' => (float) ($d['label_width_mm'] ?? 63.5),
            'label_height_mm' => (float) ($d['label_height_mm'] ?? 33.9),
            'margin_mm' => (float) ($d['margin_mm'] ?? 10),
            'gutter_mm' => (float) ($d['gutter_mm'] ?? 2.5),
            'font_size_pt' => max(5, min(24, (int) ($d['font_size_pt'] ?? 9))),
            'show_title' => !empty($d['show_title']) ? 1 : 0,
            'show_identifier' => !empty($d['show_identifier']) ? 1 : 0,
            'show_repository' => !empty($d['show_repository']) ? 1 : 0,
            'show_barcode' => !empty($d['show_barcode']) ? 1 : 0,
            'barcode_source' => in_array($d['barcode_source'] ?? '', self::BARCODE_SOURCES, true) ? $d['barcode_source'] : 'identifier',
            'show_qr' => !empty($d['show_qr']) ? 1 : 0,
            'qr_target' => in_array($d['qr_target'] ?? '', ['url', 'identifier'], true) ? $d['qr_target'] : 'url',
            'is_default' => !empty($d['is_default']) ? 1 : 0,
        ];

        if ($row['is_default']) {
            DB::table('label_template')->update(['is_default' => 0]);
        }

        if ($id) {
            DB::table('label_template')->where('id', $id)->update($row);

            return $id;
        }

        return (int) DB::table('label_template')->insertGetId($row);
    }

    public function deleteTemplate(int $id): void
    {
        DB::table('label_template')->where('id', $id)->delete();
    }

    // ---- record resolution for a batch ------------------------------------

    /**
     * Resolve a set of information objects into label rows.
     *
     * @param int[] $ids
     * @return array<int,array{id:int,slug:?string,identifier:?string,title:?string,repository:?string,accession:?string,call_number:?string,isbn:?string}>
     */
    public function resolveByIds(array $ids, string $culture = 'en'): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids)) {
            return [];
        }

        return $this->baseRecordQuery($culture)->whereIn('io.id', $ids)->get()->map(fn ($r) => $this->mapRow($r))->all();
    }

    /**
     * Resolve what staff type: database ids, slugs or reference identifiers
     * (HRD/1955), in the order given. Only ids worked before, and staff never see
     * those. With $withChildren every record below each one follows it, in
     * hierarchy order, so a whole series or fonds can be labelled at once.
     *
     * @param string[] $tokens
     */
    public function resolveTokens(array $tokens, bool $withChildren = false, string $culture = 'en', int $limit = 500): array
    {
        $ids = [];
        foreach ($tokens as $tok) {
            $tok = trim((string) $tok);
            if ('' === $tok) {
                continue;
            }
            $id = ctype_digit($tok) ? (int) $tok : 0;
            if (!$id) {
                $id = (int) DB::table('slug')->where('slug', $tok)->value('object_id');
            }
            if (!$id) {
                $id = (int) DB::table('information_object')->where('identifier', $tok)->orderBy('lft')->value('id');
            }
            if ($id > 1 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        $order = [];
        foreach ($ids as $id) {
            $order[] = $id;
            if ($withChildren) {
                $n = DB::table('information_object')->where('id', $id)->first(['lft', 'rgt']);
                if ($n && $n->rgt - $n->lft > 1) {
                    foreach (DB::table('information_object')->where('lft', '>', $n->lft)->where('rgt', '<', $n->rgt)->orderBy('lft')->pluck('id') as $c) {
                        $order[] = (int) $c;
                    }
                }
            }
        }
        $order = array_slice(array_values(array_unique($order)), 0, $limit);
        if (!$order) {
            return [];
        }
        $rows = [];
        foreach ($this->baseRecordQuery($culture)->whereIn('io.id', $order)->get() as $r) {
            $rows[(int) $r->id] = $this->mapRow($r);
        }

        return array_values(array_filter(array_map(fn ($id) => $rows[$id] ?? null, $order)));
    }

    public function resolveByRepository(int $repositoryId, string $culture = 'en', int $limit = 500): array
    {
        if ($repositoryId <= 0) {
            return [];
        }

        return $this->baseRecordQuery($culture)
            ->where('io.repository_id', $repositoryId)
            ->where('io.id', '>', 1)
            ->limit($limit)
            ->get()->map(fn ($r) => $this->mapRow($r))->all();
    }

    /** Repositories for the batch picker: id => name. */
    public function repositoryOptions(string $culture = 'en'): array
    {
        $out = [];
        try {
            $rows = DB::table('repository as r')
                ->join('actor_i18n as ai', function ($j) use ($culture) {
                    $j->on('ai.id', '=', 'r.id')->where('ai.culture', '=', $culture);
                })
                ->orderBy('ai.authorized_form_of_name')
                ->get(['r.id', 'ai.authorized_form_of_name as name']);
            foreach ($rows as $r) {
                $out[(int) $r->id] = (string) $r->name;
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // repositories optional
        }

        return $out;
    }

    private function baseRecordQuery(string $culture)
    {
        return DB::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function ($j) use ($culture) {
                $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', $culture);
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'io.id')
            // A description usually inherits its repository from the fonds; the
            // label showed none for every lower-level record.
            ->leftJoin('actor_i18n as ri', function ($j) use ($culture) {
                $j->on('ri.id', '=', DB::raw('(SELECT a.repository_id FROM information_object a WHERE a.lft <= io.lft AND a.rgt >= io.rgt AND a.repository_id IS NOT NULL ORDER BY a.lft DESC LIMIT 1)'))
                    ->where('ri.culture', '=', $culture);
            })
            ->select([
                'io.id',
                'io.identifier',
                'ioi.title',
                's.slug',
                'ri.authorized_form_of_name as repository',
            ]);
    }

    private function mapRow(object $r): array
    {
        $oid = (int) $r->id;

        return [
            'id' => $oid,
            'slug' => $r->slug ?? null,
            'identifier' => $r->identifier ?? null,
            'title' => $r->title ?? null,
            'repository' => $r->repository ?? null,
            'accession' => $this->accessionNumber($oid),
            'call_number' => $this->safe('library_item', $oid, 'call_number'),
            'isbn' => $this->safe('library_item', $oid, 'isbn'),
            // The item barcode recorded with the physical location (gallery and archive items).
            'item_barcode' => $this->safe('information_object_physical_location', $oid, 'barcode'),
        ];
    }

    /** Accessions link to a description through relation (type 167), not a column. */
    private function accessionNumber(int $oid): ?string
    {
        try {
            $v = DB::table('relation as r')->join('accession as a', function ($j) {
                $j->on('a.id', '=', 'r.object_id')->orOn('a.id', '=', 'r.subject_id');
            })->where('r.type_id', 167)
                ->where(function ($q) use ($oid) { $q->where('r.subject_id', $oid)->orWhere('r.object_id', $oid); })
                ->value('a.identifier');

            return null !== $v ? (string) $v : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function safe(string $table, int $oid, string $col = 'identifier'): ?string
    {
        try {
            $v = DB::table($table)->where('information_object_id', $oid)->value($col);

            return $v !== null ? (string) $v : null;
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return null;
        }
    }
}
