<?php

namespace AhgAccessionManage\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Offers and appraisal-out decisions (#262).
 *
 * An offer is recorded before any accession exists: who offered what, when,
 * and what was decided. An appraisal-out decision records material inside an
 * accepted accession that was not kept. Both use the same outcome, reason and
 * decision-maker fields, in the one table accession_offer.
 */
class AccessionOfferService
{
    public const TYPE_OFFER = 'offer';
    public const TYPE_APPRAISAL_OUT = 'appraisal_out';

    public const OUTCOMES = [
        'pending' => 'Pending',
        'accepted' => 'Accepted',
        'accepted_in_part' => 'Accepted in part',
        'declined' => 'Declined',
        'referred' => 'Referred to another repository',
        'withdrawn' => 'Withdrawn by the donor',
    ];

    /** Outcomes open to an appraisal-out decision (the material was not kept). */
    public const APPRAISAL_OUT_OUTCOMES = ['declined', 'referred', 'withdrawn'];

    /** Outcomes that must carry a reason and a decision-maker. */
    public const REASONED_OUTCOMES = ['declined', 'referred'];

    /** Outcomes after which an accession can be created from the offer. */
    public const ACCEPTED_OUTCOMES = ['accepted', 'accepted_in_part'];

    public const REASONS = [
        'out_of_scope' => 'Outside the collecting policy',
        'duplicate' => 'Duplicates existing holdings',
        'condition' => 'Physical condition',
        'restrictions' => 'Unacceptable restrictions or terms',
        'resources' => 'Insufficient resources to care for it',
        'legal' => 'Legal or ownership concerns',
        'better_home' => 'Better suited to another repository',
        'low_value' => 'Low archival value',
        'other' => 'Other (explain in the note)',
    ];

    public function installed(): bool
    {
        try {
            return DB::schema()->hasTable('accession_offer');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Check a submitted record. Returns field => message; empty when valid.
     */
    public function validate(array $d): array
    {
        $errors = [];
        $type = $d['record_type'] ?? self::TYPE_OFFER;
        $outcome = $d['outcome'] ?? 'pending';

        if (!in_array($type, [self::TYPE_OFFER, self::TYPE_APPRAISAL_OUT], true)) {
            $errors['record_type'] = 'Unknown record type.';
        }
        if ('' === trim((string) ($d['description'] ?? ''))) {
            $errors['description'] = 'Describe the material.';
        }

        if (self::TYPE_OFFER === $type) {
            if ('' === trim((string) ($d['offeror_name'] ?? ''))) {
                $errors['offeror_name'] = 'Name the donor or offeror.';
            }
            if (!$this->isDate($d['offer_date'] ?? null)) {
                $errors['offer_date'] = 'Give the date of the offer (YYYY-MM-DD).';
            }
            if (!isset(self::OUTCOMES[$outcome])) {
                $errors['outcome'] = 'Unknown outcome.';
            }
        } else {
            if ((int) ($d['accession_id'] ?? 0) <= 0) {
                $errors['accession_id'] = 'An appraisal-out decision belongs to an accession.';
            }
            if (!in_array($outcome, self::APPRAISAL_OUT_OUTCOMES, true)) {
                $errors['outcome'] = 'Choose what happened to the material not kept.';
            }
        }

        if ('pending' !== $outcome) {
            if ('' === trim((string) ($d['decision_maker'] ?? ''))) {
                $errors['decision_maker'] = 'Name the person or body that made the decision.';
            }
            if (!$this->isDate($d['decided_at'] ?? null)) {
                $errors['decided_at'] = 'Give the date of the decision (YYYY-MM-DD).';
            }
        }

        if (in_array($outcome, self::REASONED_OUTCOMES, true)) {
            $code = (string) ($d['reason_code'] ?? '');
            if (!isset(self::REASONS[$code])) {
                $errors['reason_code'] = 'A reason is required for this outcome.';
            } elseif ('other' === $code && '' === trim((string) ($d['reason_note'] ?? ''))) {
                $errors['reason_note'] = 'Explain the reason.';
            }
        }

        if ('referred' === $outcome && '' === trim((string) ($d['referred_to'] ?? ''))) {
            $errors['referred_to'] = 'Name the repository the material was referred to.';
        }

        return $errors;
    }

    /**
     * Create or update a record. Throws \InvalidArgumentException carrying the
     * validation errors (json) when the record is refused.
     */
    public function save(array $d, ?int $id, ?int $userId): int
    {
        $d['decided_at'] = $d['decided_at'] ?? null;
        if (($d['outcome'] ?? 'pending') !== 'pending' && empty($d['decided_at'])) {
            $d['decided_at'] = date('Y-m-d');
        }

        $errors = $this->validate($d);
        if ($errors) {
            throw new \InvalidArgumentException(json_encode($errors));
        }

        $outcome = $d['outcome'] ?? 'pending';
        $type = $d['record_type'] ?? self::TYPE_OFFER;
        $offerorName = trim((string) ($d['offeror_name'] ?? ''));
        $scheduleId = (int) ($d['retention_schedule_id'] ?? 0) ?: null;
        $decidedAt = 'pending' === $outcome ? null : $d['decided_at'];
        $reasoned = in_array($outcome, self::REASONED_OUTCOMES, true) || 'accepted_in_part' === $outcome;

        $row = [
            'record_type' => $type,
            'offeror_name' => '' === $offerorName ? null : $offerorName,
            'offeror_actor_id' => '' === $offerorName ? null : $this->resolveDonor($offerorName),
            'offer_date' => $this->isDate($d['offer_date'] ?? null) ? $d['offer_date'] : null,
            'description' => trim((string) $d['description']),
            'extent' => $this->nullable($d['extent'] ?? null),
            'material_dates' => $this->nullable($d['material_dates'] ?? null),
            'outcome' => $outcome,
            'reason_code' => $reasoned && isset(self::REASONS[$d['reason_code'] ?? '']) ? $d['reason_code'] : null,
            'reason_note' => $this->nullable($d['reason_note'] ?? null),
            'referred_to' => 'referred' === $outcome ? $this->nullable($d['referred_to'] ?? null) : null,
            'decision_maker' => 'pending' === $outcome ? null : $this->nullable($d['decision_maker'] ?? null),
            'decided_at' => $decidedAt,
            'appraisal_template_id' => (int) ($d['appraisal_template_id'] ?? 0) ?: null,
            'appraisal_criteria' => $this->nullable($d['appraisal_criteria'] ?? null),
            'retention_schedule_id' => $scheduleId,
            'disposal_due' => $this->disposalDue($scheduleId, $decidedAt),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if (self::TYPE_APPRAISAL_OUT === $type) {
            $row['accession_id'] = (int) $d['accession_id'];
        }

        $existing = $id ? $this->get($id) : null;
        if ($existing) {
            // Who recorded the decision changes only when the decision does.
            if ($existing->outcome !== $outcome || $existing->decided_at !== $decidedAt) {
                $row['decided_by'] = 'pending' === $outcome ? null : $userId;
            }
            DB::table('accession_offer')->where('id', $id)->update($row);

            return $id;
        }

        $row['decided_by'] = 'pending' === $outcome ? null : $userId;
        $row['created_by'] = $userId;
        $row['created_at'] = $row['updated_at'];

        return (int) DB::table('accession_offer')->insertGetId($row);
    }

    public function get(int $id): ?object
    {
        $row = DB::table('accession_offer')->where('id', $id)->first();
        if (!$row) {
            return null;
        }

        $row->accession_identifier = null;
        $row->accession_slug = null;
        if ($row->accession_id) {
            $row->accession_identifier = DB::table('accession')->where('id', $row->accession_id)->value('identifier');
            $row->accession_slug = DB::table('slug')->where('object_id', $row->accession_id)->value('slug');
        }

        $row->retention_schedule = null;
        if ($row->retention_schedule_id && $this->hasTable('retention_schedule')) {
            $row->retention_schedule = DB::table('retention_schedule')
                ->where('id', $row->retention_schedule_id)
                ->select('code', 'title', 'disposal_action')
                ->first();
        }

        $row->appraisal_template = null;
        if ($row->appraisal_template_id && $this->hasTable('accession_appraisal_template')) {
            $row->appraisal_template = DB::table('accession_appraisal_template')
                ->where('id', $row->appraisal_template_id)
                ->value('name');
        }

        return $row;
    }

    /**
     * Search by donor, date, outcome, reason, type and accession.
     *
     * The date range matches either the offer date or the decision date, so an
     * offer is found by when it came in as well as when it was decided.
     */
    public function search(array $f, int $page = 1, int $limit = 25): array
    {
        $q = DB::table('accession_offer as o');

        if (!empty($f['record_type'])) {
            $q->where('o.record_type', $f['record_type']);
        }
        if (!empty($f['outcome'])) {
            $q->where('o.outcome', $f['outcome']);
        }
        if (!empty($f['reason_code'])) {
            $q->where('o.reason_code', $f['reason_code']);
        }
        if (!empty($f['accession_id'])) {
            $q->where('o.accession_id', (int) $f['accession_id']);
        }
        if (!empty($f['donor'])) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($f['donor'])).'%';
            $actorIds = DB::table('actor_i18n')->where('authorized_form_of_name', 'like', $like)->pluck('id')->all();
            $q->where(function ($w) use ($like, $actorIds) {
                $w->where('o.offeror_name', 'like', $like);
                if ($actorIds) {
                    $w->orWhereIn('o.offeror_actor_id', $actorIds);
                }
            });
        }
        // Due for disposal on or before this date (retention schedule set).
        if ($this->isDate($f['due_by'] ?? null)) {
            $q->whereNotNull('o.disposal_due')->where('o.disposal_due', '<=', $f['due_by']);
        }
        $from = $this->isDate($f['date_from'] ?? null) ? $f['date_from'] : null;
        $to = $this->isDate($f['date_to'] ?? null) ? $f['date_to'] : null;
        if ($from || $to) {
            $q->where(function ($w) use ($from, $to) {
                foreach (['o.offer_date', 'o.decided_at'] as $col) {
                    $w->orWhere(function ($c) use ($col, $from, $to) {
                        if ($from) {
                            $c->where($col, '>=', $from);
                        }
                        if ($to) {
                            $c->where($col, '<=', $to);
                        }
                    });
                }
            });
        }

        $total = (clone $q)->count();
        $rows = $q->orderByDesc(DB::raw('COALESCE(o.decided_at, o.offer_date)'))
            ->orderByDesc('o.id')
            ->offset(max(0, $page - 1) * $limit)
            ->limit($limit)
            ->get()
            ->all();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Counts by outcome and reason over a period, dated by the decision (or by
     * the offer date while still pending).
     */
    public function outcomeReport(?string $from, ?string $to, ?string $type = null): array
    {
        $date = DB::raw('COALESCE(decided_at, offer_date)');
        $q = DB::table('accession_offer')
            ->select('record_type', 'outcome', 'reason_code', DB::raw('COUNT(*) as total'))
            ->groupBy('record_type', 'outcome', 'reason_code')
            ->orderBy('record_type')
            ->orderBy('outcome')
            ->orderBy('reason_code');

        if ($type) {
            $q->where('record_type', $type);
        }
        if ($this->isDate($from)) {
            $q->where($date, '>=', $from);
        }
        if ($this->isDate($to)) {
            $q->where($date, '<=', $to);
        }

        return $q->get()->all();
    }

    /** Donor names for the offeror field's suggestions. */
    public function donorNames(int $limit = 1000): array
    {
        return DB::table('donor')
            ->join('actor_i18n', 'donor.id', '=', 'actor_i18n.id')
            ->whereNotNull('actor_i18n.authorized_form_of_name')
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->limit($limit)
            ->distinct()
            ->pluck('actor_i18n.authorized_form_of_name')
            ->all();
    }

    /** The donor whose name matches exactly, or null for a free-text offeror. */
    public function resolveDonor(string $name): ?int
    {
        $id = DB::table('donor')
            ->join('actor_i18n', 'donor.id', '=', 'actor_i18n.id')
            ->where('actor_i18n.authorized_form_of_name', trim($name))
            ->value('donor.id');

        return $id ? (int) $id : null;
    }

    public function retentionSchedules(): array
    {
        if (!$this->hasTable('retention_schedule')) {
            return [];
        }

        return DB::table('retention_schedule')
            ->where('is_active', 1)
            ->orderBy('code')
            ->select('id', 'code', 'title')
            ->get()
            ->all();
    }

    public function appraisalTemplates(): array
    {
        if (!$this->hasTable('accession_appraisal_template')) {
            return [];
        }

        return DB::table('accession_appraisal_template')->orderBy('name')->select('id', 'name')->get()->all();
    }

    /**
     * When the record falls due under its disposal authority: the decision
     * date plus the schedule's active and dormant years. Null until decided.
     */
    public function disposalDue(?int $scheduleId, ?string $decidedAt): ?string
    {
        if (!$scheduleId || !$this->isDate($decidedAt) || !$this->hasTable('retention_schedule')) {
            return null;
        }
        $s = DB::table('retention_schedule')->where('id', $scheduleId)->first();
        if (!$s) {
            return null;
        }
        $years = (int) $s->active_period_years + (int) $s->dormant_period_years;

        return (new \DateTimeImmutable($decidedAt))->modify('+'.$years.' years')->format('Y-m-d');
    }

    /**
     * Create the accession an accepted offer becomes, and link the two.
     * Returns the accession id.
     */
    public function createAccession(int $offerId, ?int $userId, string $culture = 'en'): int
    {
        $offer = $this->get($offerId);
        if (!$offer || self::TYPE_OFFER !== $offer->record_type) {
            throw new \InvalidArgumentException('Offer not found.');
        }
        if (!in_array($offer->outcome, self::ACCEPTED_OUTCOMES, true)) {
            throw new \InvalidArgumentException('Only an accepted offer becomes an accession.');
        }
        if ($offer->accession_id) {
            return (int) $offer->accession_id;
        }

        $title = mb_substr(preg_replace('/\s+/', ' ', $offer->description), 0, 250);
        $accessionId = AccessionCrudService::create([
            'title' => $title,
            'date' => $offer->decided_at ?: date('Y-m-d'),
            'scopeAndContent' => $offer->description,
            'receivedExtentUnits' => $offer->extent,
            'sourceOfAcquisition' => $offer->offeror_name,
            'appraisal' => $offer->appraisal_criteria,
            'userId' => $userId,
        ], $culture);

        DB::table('accession_offer')->where('id', $offerId)->update([
            'accession_id' => $accessionId,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        if ($offer->offeror_actor_id && class_exists('\QubitTerm') && class_exists('\AhgCore\Services\RelationService')) {
            \AhgCore\Services\RelationService::save([
                'subject_id' => $accessionId,
                'object_id' => (int) $offer->offeror_actor_id,
                'type_id' => \QubitTerm::DONOR_ID,
            ], $culture);
        }

        try {
            (new AccessionIntakeService())->addTimelineEvent(
                $accessionId,
                AccessionIntakeService::EVENT_NOTE,
                $userId,
                'Created from offer #'.$offerId,
                ['offer_id' => $offerId]
            );
        } catch (\Throwable $e) {
            // The link lives on the offer; the timeline line is a convenience.
        }

        return $accessionId;
    }

    /**
     * RiC-O (JSON-LD) for the appraisal: a rico:Activity, recorded whether or
     * not anything was acquired.
     */
    public function toRico(object $o, string $baseUri): array
    {
        $base = rtrim($baseUri, '/');
        $activity = [
            '@id' => $base.'/admin/accessions/offers/'.$o->id.'#appraisal',
            '@type' => 'rico:Activity',
            'rico:hasActivityType' => [
                '@type' => 'rico:ActivityType',
                'rico:name' => self::TYPE_OFFER === $o->record_type ? 'Appraisal of an offer' : 'Appraisal (material not kept)',
            ],
            'rico:name' => (self::OUTCOMES[$o->outcome] ?? $o->outcome).': '.mb_substr($o->description, 0, 120),
            'rico:affectsOrAffected' => array_filter([
                '@type' => 'rico:RecordSet',
                'rico:scopeAndContent' => $o->description,
                'rico:hasExtent' => $o->extent ? ['@type' => 'rico:RecordSetExtent', 'rico:textualValue' => $o->extent] : null,
                'rico:isAssociatedWithDate' => $o->material_dates ? ['@type' => 'rico:Date', 'rico:expressedDate' => $o->material_dates] : null,
            ]),
        ];

        $note = 'Outcome: '.(self::OUTCOMES[$o->outcome] ?? $o->outcome);
        if ($o->reason_code) {
            $note .= '. Reason: '.(self::REASONS[$o->reason_code] ?? $o->reason_code);
        }
        if ($o->reason_note) {
            $note .= '. '.$o->reason_note;
        }
        if ($o->referred_to) {
            $note .= '. Referred to: '.$o->referred_to;
        }
        $activity['rico:descriptiveNote'] = $note;

        if ($o->decided_at) {
            $activity['rico:isAssociatedWithDate'] = [
                '@type' => 'rico:SingleDate',
                'rico:normalizedDateValue' => $o->decided_at,
            ];
        }
        if ($o->decision_maker) {
            $activity['rico:isOrWasPerformedBy'] = ['@type' => 'rico:Agent', 'rico:name' => $o->decision_maker];
        }
        if ($o->offeror_name) {
            $activity['rico:hasOrHadParticipant'] = array_filter([
                '@id' => $o->offeror_actor_id ? $base.'/actor/'.$o->offeror_actor_id : null,
                '@type' => 'rico:Agent',
                'rico:name' => $o->offeror_name,
            ]);
        }
        if ($o->appraisal_criteria || $o->appraisal_template) {
            $activity['rico:isOrWasRegulatedBy'] = array_filter([
                '@type' => 'rico:Rule',
                'rico:name' => $o->appraisal_template ?: 'Appraisal criteria',
                'rico:descriptiveNote' => $o->appraisal_criteria,
            ]);
        }
        if ($o->accession_id) {
            $accession = [
                '@id' => $base.'/accession/'.($o->accession_slug ?: $o->accession_id),
                '@type' => 'rico:RecordResource',
                'rico:identifier' => $o->accession_identifier,
            ];
            if (self::TYPE_OFFER === $o->record_type) {
                $activity['rico:resultsOrResultedIn'] = $accession;
            } else {
                // Material appraised out of an accession was part of it.
                $activity['rico:affectsOrAffected']['rico:isOrWasIncludedIn'] = $accession;
            }
        }

        return [
            '@context' => ['rico' => 'https://www.ica.org/standards/RiC/ontology#'],
            '@graph' => [$activity],
        ];
    }

    protected function isDate($v): bool
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $v));

        return checkdate($m, $d, $y);
    }

    protected function nullable($v): ?string
    {
        $v = trim((string) $v);

        return '' === $v ? null : $v;
    }

    protected function hasTable(string $t): bool
    {
        static $cache = [];

        try {
            return $cache[$t] ??= DB::schema()->hasTable($t);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
