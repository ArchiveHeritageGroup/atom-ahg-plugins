<?php

/**
 * ProvenanceProposalService
 *
 * Copyright (C) 2026 Johan Pieterse
 * Plain Sailing Information Systems
 * Licensed under the GNU Affero General Public License v3.0 or later.
 */

namespace AhgAccessionManage\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Accession provenance carried into the description (atom-ahg-plugins#259,
 * twin of heratio#1846).
 *
 * A description linked to one or more accessions (base relation, type
 * ACCESSION_ID) is offered two proposals:
 *
 *   ISAD(G) 3.2.3 Archival history          <- CAAIS 2.2 custodial history
 *   ISAD(G) 3.2.4 Immediate source of acq.  <- CAAIS 2.1 source + 1.5 method
 *
 * Proposals are worked out from the accessions every time they are asked for,
 * so nothing is stored until the archivist decides. Each decision (accepted,
 * edited, declined) is one row in accession_provenance_decision, with the
 * reviewer, the time and a hash of the proposal it answered. When the
 * accessions later change, the proposal no longer matches that hash and the
 * description is shown as possibly out of date; its text is never touched.
 */
class ProvenanceProposalService
{
    public const TABLE = 'accession_provenance_decision';

    /** information_object_i18n column => ISAD(G) element. */
    public const FIELDS = [
        'archival_history' => '3.2.3',
        'acquisition' => '3.2.4',
    ];

    /** QubitTerm ids, literal so this runs outside Symfony. */
    private const RELATION_ACCESSION = 167;

    private string $culture;

    public function __construct(?string $culture = null)
    {
        $this->culture = $culture ?? self::currentCulture();
    }

    public function installed(): bool
    {
        try {
            return DB::schema()->hasTable(self::TABLE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The accessions linked to a description, with what the proposals need.
     * Also the public entry point for the RiC-O export (accession and source
     * agent ids).
     */
    public function sourcesFor(int $ioId): array
    {
        $rows = DB::table('relation')
            ->join('accession', 'accession.id', '=', 'relation.object_id')
            ->leftJoin('slug', 'slug.object_id', '=', 'accession.id')
            ->where('relation.subject_id', $ioId)
            ->where('relation.type_id', self::RELATION_ACCESSION)
            ->orderBy('relation.id')
            ->get(['accession.id', 'accession.identifier', 'accession.date', 'accession.acquisition_type_id',
                'accession.source_culture', 'slug.slug'])
            ->all();

        if ([] === $rows) {
            return [];
        }

        if (!class_exists(CaaisProfileService::class, false)) {
            require_once __DIR__.'/CaaisProfileService.php';
        }
        $caais = new CaaisProfileService($this->culture);
        $hasConfidentiality = DB::schema()->hasTable('accession_caais_source');

        $out = [];
        foreach ($rows as $a) {
            $i18n = DB::table('accession_i18n')->where('id', $a->id)
                ->whereIn('culture', array_unique([$this->culture, (string) $a->source_culture]))
                ->orderByRaw('culture = ? DESC', [$this->culture])
                ->first(['archival_history', 'source_of_acquisition', 'title']);

            $confidential = $hasConfidentiality
                ? DB::table('accession_caais_source')->where('accession_id', $a->id)
                    ->whereNotNull('confidentiality')->where('confidentiality', '<>', '')
                    ->pluck('actor_id')->map(fn ($v) => (int) $v)->all()
                : [];

            $sources = [];
            $withheld = 0;
            foreach ($caais->sources((int) $a->id) as $s) {
                if (in_array($s['id'], $confidential, true)) {
                    ++$withheld;

                    continue;
                }
                $sources[] = $s;
            }

            $out[] = [
                'id' => (int) $a->id,
                'identifier' => (string) $a->identifier,
                'slug' => $a->slug,
                'title' => $i18n->title ?? null,
                'date' => $a->date ? substr((string) $a->date, 0, 10) : null,
                'method' => $a->acquisition_type_id ? $this->termName((int) $a->acquisition_type_id) : null,
                'custodial_history' => trim((string) ($i18n->archival_history ?? '')),
                'source_of_acquisition' => trim((string) ($i18n->source_of_acquisition ?? '')),
                'sources' => $sources,
                'withheld' => $withheld,
            ];
        }

        return $out;
    }

    /**
     * The proposal wording in the reviewer's language when a translation exists
     * (symfony i18n catalogue), else English. Placeholders as in __().
     */
    private static function t(string $text, array $args = []): string
    {
        if (class_exists('sfContext', false) && \sfContext::hasInstance()) {
            return (string) \sfContext::getInstance()->getI18N()->__($text, $args);
        }

        return strtr($text, $args);
    }

    /** 3.2.3 from CAAIS 2.2. Several accessions: one labelled paragraph each. */
    public static function composeArchivalHistory(array $accessions): string
    {
        $with = array_values(array_filter($accessions, fn ($a) => '' !== $a['custodial_history']));
        if (1 === count($accessions) && 1 === count($with)) {
            return $with[0]['custodial_history'];
        }

        return implode("\n\n", array_map(
            fn ($a) => self::t('Accession %1%: %2%', ['%1%' => $a['identifier'], '%2%' => $a['custodial_history']]),
            $with
        ));
    }

    /** 3.2.4 from CAAIS 2.1 and 1.5. One line per accession. */
    public static function composeAcquisition(array $accessions): string
    {
        $lines = [];
        foreach ($accessions as $a) {
            $who = implode('; ', array_filter(array_map(fn ($s) => trim((string) $s['name']), $a['sources'])));
            if ('' === $who && 0 === $a['withheld']) {
                $who = $a['source_of_acquisition'];
            }
            $method = trim((string) $a['method']);
            if ('' === $who && '' === $method) {
                continue;
            }
            $line = '' === $method ? self::t('From %1%', ['%1%' => $who]) : ('' === $who ? $method : self::t('%1% from %2%', ['%1%' => $method, '%2%' => $who]));
            if ($a['date']) {
                $line .= ', '.$a['date'];
            }
            $lines[] = $line.'. '.self::t('Accession %1%.', ['%1%' => $a['identifier']]);
        }

        return implode("\n", $lines);
    }

    /**
     * Per field: the proposal, what the description holds now, the latest
     * decision and the state - none, pending, decided or outdated.
     */
    public function proposals(int $ioId): array
    {
        $accessions = $this->sourcesFor($ioId);
        $proposed = [
            'archival_history' => self::composeArchivalHistory($accessions),
            'acquisition' => self::composeAcquisition($accessions),
        ];
        $current = $this->currentText($ioId);
        $latest = $this->installed() ? $this->latestDecisions($ioId) : [];

        $out = [];
        foreach (self::FIELDS as $field => $element) {
            $text = $proposed[$field];
            $hash = self::hash($text);
            $decision = $latest[$field] ?? null;
            if (null !== $decision) {
                $state = $decision->source_hash === $hash ? 'decided' : 'outdated';
            } else {
                $state = '' === $text ? 'none' : 'pending';
            }
            $out[$field] = [
                'field' => $field,
                'element' => $element,
                'proposed' => $text,
                'hash' => $hash,
                'current' => $current[$field],
                'matches_current' => '' !== $text && self::same($text, $current[$field]),
                'decision' => $decision,
                'state' => $state,
            ];
        }

        return ['accessions' => $accessions, 'fields' => $out];
    }

    /**
     * Record the archivist's decision and apply it to the description.
     *
     * accept: writes $text (the proposal, or the archivist's edit of it);
     *         recorded as 'accepted' when unchanged, 'edited' otherwise.
     * decline: writes nothing, except that a field still holding the proposal
     *         word for word (base AtoM copies the custodial history when it
     *         creates a description from an accession) is emptied, so a
     *         declined proposal never stays in the record.
     *
     * @return string the decision recorded
     */
    public function decide(int $ioId, string $field, string $op, ?string $text, ?int $userId, ?string $userName): string
    {
        if (!isset(self::FIELDS[$field]) || !in_array($op, ['accept', 'decline'], true)) {
            throw new \InvalidArgumentException('Unknown field or decision.');
        }
        if (!$this->installed()) {
            throw new \RuntimeException('Provenance review is not installed.');
        }

        $p = $this->proposals($ioId);
        $entry = $p['fields'][$field];
        if ('' === $entry['proposed']) {
            throw new \RuntimeException('There is no proposal for this field.');
        }

        $culture = $this->writeCulture($ioId);
        $before = $entry['current'];
        $write = false;
        $final = null;

        if ('accept' === $op) {
            $final = trim(str_replace("\r\n", "\n", (string) ($text ?? $entry['proposed'])));
            if ('' === $final) {
                throw new \InvalidArgumentException('The text is empty: use Decline instead.');
            }
            $decision = self::same($final, $entry['proposed']) ? 'accepted' : 'edited';
            $write = !self::same($final, $before);
        } else {
            $decision = 'declined';
            $write = $entry['matches_current'];
        }

        DB::connection()->transaction(function () use ($ioId, $field, $final, $write, $culture, $decision, $entry, $before, $p, $userId, $userName) {
            if ($write) {
                if (!class_exists(\AtomFramework\Services\Write\WriteServiceFactory::class)) {
                    throw new \RuntimeException('Write service unavailable.');
                }
                \AtomFramework\Services\Write\WriteServiceFactory::informationObject()
                    ->updateInformationObject($ioId, [$field => $final], $culture);
            }
            DB::table(self::TABLE)->insert([
                'information_object_id' => $ioId,
                'field' => $field,
                'decision' => $decision,
                'proposed_text' => $entry['proposed'],
                'final_text' => $final,
                'previous_text' => '' === $before ? null : $before,
                'source_hash' => $entry['hash'],
                'accession_ids' => implode(',', array_column($p['accessions'], 'id')),
                'culture' => $culture,
                'reviewer_id' => $userId,
                'reviewer_name' => $userName,
                'decided_at' => date('Y-m-d H:i:s'),
            ]);
        });

        // The search index holds these fields; refresh it once the request is over.
        if ($write && class_exists('IoFormHelper') && method_exists('IoFormHelper', 'reindexAfterRequest')) {
            \IoFormHelper::reindexAfterRequest($ioId);
        }

        return $decision;
    }

    /** Every decision on a description, newest first. */
    public function history(int $ioId): array
    {
        if (!$this->installed()) {
            return [];
        }

        return DB::table(self::TABLE)->where('information_object_id', $ioId)
            ->orderByDesc('decided_at')->orderByDesc('id')->get()->all();
    }

    public static function hash(string $text): string
    {
        return sha1(self::normalise($text));
    }

    private static function same(?string $a, ?string $b): bool
    {
        return self::normalise((string) $a) === self::normalise((string) $b);
    }

    /** Line endings and surrounding blanks do not make a different text. */
    private static function normalise(string $text): string
    {
        return trim(preg_replace('/[ \t]+\n/', "\n", str_replace("\r\n", "\n", $text)));
    }

    private function latestDecisions(int $ioId): array
    {
        $out = [];
        foreach ($this->history($ioId) as $row) {
            $out[$row->field] ??= $row;
        }

        return $out;
    }

    /** The description's 3.2.3 and 3.2.4 in the culture shown, else its source culture. */
    private function currentText(int $ioId): array
    {
        $row = DB::table('information_object_i18n')->where('id', $ioId)
            ->whereIn('culture', array_unique([$this->culture, $this->sourceCulture($ioId)]))
            ->orderByRaw('culture = ? DESC', [$this->culture])
            ->first(['archival_history', 'acquisition']);

        return [
            'archival_history' => trim((string) ($row->archival_history ?? '')),
            'acquisition' => trim((string) ($row->acquisition ?? '')),
        ];
    }

    /** Write where the text was read from: the culture shown if it has a row. */
    private function writeCulture(int $ioId): string
    {
        $has = DB::table('information_object_i18n')->where('id', $ioId)->where('culture', $this->culture)->exists();

        return $has ? $this->culture : $this->sourceCulture($ioId);
    }

    private function sourceCulture(int $ioId): string
    {
        return (string) (DB::table('information_object')->where('id', $ioId)->value('source_culture') ?: 'en');
    }

    private function termName(int $id): ?string
    {
        return DB::table('term_i18n')->where('id', $id)
            ->whereIn('culture', array_unique([$this->culture, 'en']))
            ->orderByRaw('culture = ? DESC', [$this->culture])
            ->value('name');
    }

    private static function currentCulture(): string
    {
        if (class_exists('sfContext', false) && \sfContext::hasInstance()) {
            return (string) \sfContext::getInstance()->getUser()->getCulture();
        }

        return 'en';
    }
}
