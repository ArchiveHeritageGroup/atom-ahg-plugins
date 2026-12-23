<?php

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Procedure record forms: object exit (#245), conservation treatment (#240), loss and damage
 * (#242), insurance and indemnity (#239), emergency salvage (#241), documentation plan items
 * (#243), collections review (#244), deaccession, and use of collections (#247).
 *
 * One screen serves them all; what differs is the table and the fields, listed in forms().
 * Each record belongs to one description (object_id), and every save is logged in the
 * workflow history the procedure screens read.
 *
 * validate(), conservationPrefill() and deaccessionPrefill() touch no database, so the plugin's
 * CI suite (tests/procedure_records_test.php) checks them directly.
 *
 * A spec may also carry:
 *   updated  - the table has updated_at / updated_by
 *   sum      - column => fields whose values are added up on save (a review's total score)
 *   from     - the form can start from another record (param, title, button, and the
 *              options / prefill methods that list and fill from it)
 *   row_link - a record listed with field = value offers to start another form from it
 */
class SpectrumProcedureRecordService
{
    public const SCORES = ['1' => '1 - Low', '2' => '2', '3' => '3', '4' => '4', '5' => '5 - High'];
    public const YES_NO = ['0' => 'No', '1' => 'Yes'];
    public const KINDS = ['text', 'textarea', 'date', 'decimal', 'select', 'loan_out', 'valuation'];

    /** Procedure type => table, title, number field, list columns and fields. */
    public static function forms(): array
    {
        return [
            'object_exit' => [
                'table' => 'spectrum_object_exit',
                'title' => 'Object exit',
                'number' => ['exit_number', 'EX'],
                'date' => 'exit_date',
                'list' => ['exit_number', 'exit_date', 'exit_reason', 'exit_destination', 'recipient_name'],
                'fields' => [
                    'exit_number' => ['Exit number', 'text'],
                    'exit_date' => ['Exit date', 'date', 'required'],
                    'exit_reason' => ['Reason', 'select', 'required', [
                        'loan_out' => 'Loan out', 'return_to_owner' => 'Return to owner', 'conservation' => 'Conservation',
                        'exhibition' => 'Exhibition elsewhere', 'transfer' => 'Transfer', 'disposal' => 'Disposal', 'other' => 'Other',
                    ]],
                    'exit_destination' => ['Destination', 'text'],
                    'recipient_name' => ['Recipient', 'text'],
                    'recipient_contact' => ['Recipient contact', 'textarea'],
                    'recipient_address' => ['Recipient address', 'textarea'],
                    'authorization_name' => ['Authorised by', 'text', 'required'],
                    'authorization_date' => ['Authorisation date', 'date'],
                    'courier_name' => ['Courier', 'text'],
                    'expected_return_date' => ['Expected return', 'date'],
                    'packing_note' => ['Packing', 'textarea'],
                    'dispatch_note' => ['Dispatch', 'textarea'],
                    'exit_note' => ['Note', 'textarea'],
                    'workflow_state' => ['State', 'select', '', ['pending' => 'Pending', 'authorised' => 'Authorised', 'dispatched' => 'Dispatched', 'returned' => 'Returned']],
                ],
            ],
            'conservation' => [
                'table' => 'spectrum_conservation',
                'updated' => true,
                'from' => ['param' => 'from_check', 'title' => 'Start from a condition check', 'button' => 'Start treatment', 'options' => 'conditionRecommendations', 'prefill' => 'fromConditionCheck'],
                'title' => 'Conservation treatment',
                'number' => ['conservation_reference', 'CT'],
                'date' => 'treatment_date',
                'list' => ['conservation_reference', 'treatment_date', 'treatment_type', 'conservator_name', 'workflow_state'],
                'fields' => [
                    'conservation_reference' => ['Reference', 'text'],
                    'treatment_type' => ['Treatment type', 'text'],
                    'report_reference' => ['Condition report', 'text'],
                    'treatment_date' => ['Start date', 'date', 'required'],
                    'treatment_end_date' => ['End date', 'date'],
                    'conservator_name' => ['Conservator', 'text', 'required'],
                    'conservator_organization' => ['Organisation', 'text'],
                    'condition_before' => ['Condition before', 'textarea'],
                    'treatment_proposal' => ['Proposal', 'textarea'],
                    'treatment_performed' => ['Treatment carried out', 'textarea'],
                    'materials_used' => ['Materials', 'textarea'],
                    'condition_after' => ['Condition after', 'textarea'],
                    'recommendations' => ['Recommendations', 'textarea'],
                    'treatment_cost' => ['Cost', 'decimal'],
                    'cost_currency' => ['Currency', 'text'],
                    'next_treatment_date' => ['Next treatment', 'date'],
                    'workflow_state' => ['State', 'select', '', ['proposed' => 'Proposed', 'approved' => 'Approved', 'in_progress' => 'In progress', 'completed' => 'Completed']],
                ],
            ],
            'loss_damage' => [
                'table' => 'spectrum_loss_damage',
                'updated' => true,
                'title' => 'Loss and damage',
                'number' => ['report_number', 'LD'],
                'date' => 'discovered_date',
                'list' => ['report_number', 'discovered_date', 'incident_type', 'claim_status', 'workflow_state'],
                'fields' => [
                    'report_number' => ['Report number', 'text'],
                    'incident_type' => ['What happened', 'select', 'required', ['damage' => 'Damage', 'loss' => 'Loss', 'theft' => 'Theft', 'destruction' => 'Destruction']],
                    'incident_date' => ['Date it happened', 'date'],
                    'discovered_date' => ['Date discovered', 'date', 'required'],
                    'incident_location' => ['Where', 'text'],
                    'description' => ['Description', 'textarea', 'required'],
                    'cause' => ['Cause', 'textarea'],
                    'reported_by' => ['Reported by', 'text', 'required'],
                    'reported_date' => ['Date reported', 'date'],
                    'police_reference' => ['Police reference', 'text'],
                    'insurance_claim_reference' => ['Insurance claim reference', 'text'],
                    'claim_amount' => ['Claim amount', 'decimal'],
                    'claim_currency' => ['Currency', 'text'],
                    'claim_status' => ['Claim', 'select', '', ['none' => 'No claim', 'lodged' => 'Lodged', 'settled' => 'Settled', 'rejected' => 'Rejected']],
                    'action_taken' => ['Action taken', 'textarea'],
                    'outcome' => ['Outcome', 'textarea'],
                    'workflow_state' => ['State', 'select', '', ['reported' => 'Reported', 'investigating' => 'Investigating', 'closed' => 'Closed']],
                ],
            ],
            'insurance' => [
                'table' => 'spectrum_insurance_policy',
                'updated' => true,
                'title' => 'Insurance and indemnity',
                'number' => null,
                'date' => 'cover_start',
                'list' => ['cover_type', 'policy_number', 'insurer', 'insured_value', 'cover_end', 'renewal_date'],
                'fields' => [
                    'cover_type' => ['Cover', 'select', 'required', ['insurance' => 'Insurance', 'indemnity' => 'Government indemnity', 'self_insured' => 'Self-insured']],
                    'policy_number' => ['Policy number', 'text'],
                    'insurer' => ['Insurer', 'text'],
                    'broker' => ['Broker', 'text'],
                    'indemnity_scheme' => ['Indemnity scheme', 'text'],
                    'insured_value' => ['Insured value', 'decimal'],
                    'currency' => ['Currency', 'text'],
                    'cover_start' => ['Cover from', 'date', 'required'],
                    'cover_end' => ['Cover to', 'date'],
                    'renewal_date' => ['Renewal date', 'date'],
                    'loan_out_id' => ['For loan out', 'loan_out'],
                    'valuation_id' => ['Based on valuation', 'valuation'],
                    'conditions' => ['Conditions', 'textarea'],
                    'policy_note' => ['Note', 'textarea'],
                ],
            ],
            'emergency_planning' => [
                'table' => 'spectrum_emergency_salvage',
                'updated' => true,
                'title' => 'Emergency salvage',
                'number' => null,
                'date' => 'review_date',
                'list' => ['salvage_priority', 'location', 'responsible_person', 'review_date'],
                'fields' => [
                    'salvage_priority' => ['Salvage priority', 'select', 'required', ['1' => '1 - Save first', '2' => '2 - Save next', '3' => '3 - Save if time allows']],
                    'location' => ['Where it is kept', 'text', 'required'],
                    'responsible_person' => ['Responsible person', 'text'],
                    'salvage_method' => ['How to remove it', 'textarea'],
                    'handling_instructions' => ['Handling', 'textarea'],
                    'packing_materials' => ['Packing materials', 'textarea'],
                    'hazards' => ['Hazards', 'textarea'],
                    'review_date' => ['Reviewed on', 'date'],
                    'salvage_note' => ['Note', 'textarea'],
                ],
            ],
            'documentation_planning' => [
                'table' => 'spectrum_documentation_plan',
                'updated' => true,
                'title' => 'Documentation plan item',
                'number' => null,
                'date' => 'target_date',
                'list' => ['task', 'priority', 'target_date', 'assigned_to', 'status'],
                'fields' => [
                    'task' => ['What needs doing', 'select', 'required', [
                        'cataloguing' => 'Cataloguing', 'photography' => 'Photography', 'measurements' => 'Measurements',
                        'inscriptions' => 'Inscriptions and marks', 'provenance' => 'Provenance research', 'condition' => 'Condition description',
                        'rights' => 'Rights', 'digitisation' => 'Digitisation', 'other' => 'Other',
                    ]],
                    'description' => ['Description', 'textarea', 'required'],
                    'standard' => ['Standard or level', 'text'],
                    'priority' => ['Priority', 'select', 'required', ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low']],
                    'target_date' => ['Target date', 'date'],
                    'assigned_to' => ['Assigned to', 'text'],
                    'status' => ['Status', 'select', 'required', ['open' => 'Open', 'in_progress' => 'In progress', 'done' => 'Done', 'deferred' => 'Deferred']],
                    'completed_date' => ['Completed on', 'date'],
                    'plan_note' => ['Note', 'textarea'],
                ],
            ],
            'collections_review' => [
                'table' => 'spectrum_collections_review',
                'updated' => true,
                'title' => 'Collections review',
                'number' => ['review_reference', 'RV'],
                'date' => 'review_date',
                'list' => ['review_reference', 'review_date', 'reviewer', 'total_score', 'recommended_action'],
                'sum' => ['total_score' => ['score_significance', 'score_condition', 'score_relevance', 'score_documentation', 'score_use']],
                'row_link' => ['field' => 'recommended_action', 'value' => 'deaccession', 'type' => 'deaccession', 'param' => 'from_review', 'label' => 'Start deaccession'],
                'fields' => [
                    'review_reference' => ['Reference', 'text'],
                    'review_round' => ['Review or project', 'text'],
                    'review_date' => ['Review date', 'date', 'required'],
                    'reviewer' => ['Reviewer', 'text', 'required'],
                    'score_significance' => ['Significance', 'select', '', self::SCORES],
                    'score_condition' => ['Condition', 'select', '', self::SCORES],
                    'score_relevance' => ['Fit with collecting policy', 'select', '', self::SCORES],
                    'score_documentation' => ['Documentation', 'select', '', self::SCORES],
                    'score_use' => ['Use and potential', 'select', '', self::SCORES],
                    'recommended_action' => ['Recommended action', 'select', 'required', [
                        'retain' => 'Retain', 'improve_documentation' => 'Improve documentation', 'conserve' => 'Conserve',
                        'research' => 'Research further', 'transfer' => 'Transfer', 'deaccession' => 'Deaccession',
                    ]],
                    'rationale' => ['Rationale', 'textarea'],
                    'status' => ['Status', 'select', '', ['draft' => 'Draft', 'agreed' => 'Agreed', 'actioned' => 'Actioned']],
                ],
            ],
            'deaccession' => [
                'table' => 'spectrum_deaccession',
                'updated' => true,
                'title' => 'Deaccession',
                'number' => ['deaccession_number', 'DA'],
                'date' => 'deaccession_date',
                'list' => ['deaccession_number', 'deaccession_date', 'disposal_method', 'workflow_state'],
                'from' => ['param' => 'from_review', 'title' => 'Start from a collections review', 'button' => 'Start deaccession', 'options' => 'reviewsRecommendingDeaccession', 'prefill' => 'fromReview'],
                'fields' => [
                    'deaccession_number' => ['Deaccession number', 'text'],
                    'proposal_date' => ['Proposed on', 'date'],
                    'deaccession_date' => ['Deaccession date', 'date', 'required'],
                    'deaccession_reason' => ['Reason', 'textarea', 'required'],
                    'authorized_by' => ['Authorised by', 'text'],
                    'authorization_date' => ['Authorisation date', 'date'],
                    'disposal_method' => ['Disposal method', 'select', '', [
                        'sale' => 'Sale', 'exchange' => 'Exchange', 'transfer' => 'Transfer to another institution',
                        'gift' => 'Gift', 'return' => 'Return to owner or community', 'destruction' => 'Destruction',
                    ]],
                    'disposal_date' => ['Disposal date', 'date'],
                    'disposal_recipient' => ['Recipient', 'text'],
                    'disposal_price' => ['Price', 'decimal'],
                    'disposal_currency' => ['Currency', 'text'],
                    'new_owner' => ['New owner', 'text'],
                    'new_owner_contact' => ['New owner contact', 'textarea'],
                    'legal_requirements_met' => ['Legal requirements met', 'select', '', self::YES_NO],
                    'documentation_complete' => ['Documentation complete', 'select', '', self::YES_NO],
                    'deaccession_note' => ['Note', 'textarea'],
                    'workflow_state' => ['State', 'select', '', ['proposed' => 'Proposed', 'approved' => 'Approved', 'completed' => 'Completed', 'cancelled' => 'Cancelled']],
                ],
            ],
            'use_of_collections' => [
                'table' => 'spectrum_collection_use',
                'updated' => true,
                'title' => 'Use of collections',
                'number' => ['use_reference', 'UC'],
                'date' => 'use_date',
                'list' => ['use_reference', 'use_date', 'use_type', 'user_name'],
                'fields' => [
                    'use_reference' => ['Reference', 'text'],
                    'use_type' => ['Use', 'select', 'required', [
                        'handling' => 'Handling session', 'research_visit' => 'Research visit', 'study' => 'Study or teaching',
                        'filming' => 'Filming', 'photography' => 'Photography', 'event' => 'Event', 'education' => 'Education programme',
                        'other' => 'Other',
                    ]],
                    'use_date' => ['Date', 'date', 'required'],
                    'end_date' => ['Until', 'date'],
                    'user_name' => ['Who used it', 'text', 'required'],
                    'organisation' => ['Organisation', 'text'],
                    'purpose' => ['Purpose', 'textarea'],
                    'supervised_by' => ['Supervised by', 'text'],
                    'conditions' => ['Conditions', 'textarea'],
                    'outcome' => ['Outcome', 'textarea'],
                    'fee' => ['Fee', 'decimal'],
                    'currency' => ['Currency', 'text'],
                    'use_note' => ['Note', 'textarea'],
                ],
            ],
        ];
    }

    public static function form(string $type): ?array
    {
        return self::forms()[$type] ?? null;
    }

    public static function records(string $type, int $objectId): array
    {
        $f = self::form($type);

        return DB::table($f['table'])->where('object_id', $objectId)
            ->orderByDesc($f['date'])->orderByDesc('id')->get()->all();
    }

    public static function find(string $type, int $objectId, int $id): ?object
    {
        $f = self::form($type);

        return DB::table($f['table'])->where('object_id', $objectId)->where('id', $id)->first();
    }

    /** Choices for the link fields: this object's loans out and valuations. */
    public static function linkOptions(int $objectId): array
    {
        $loans = [];
        foreach (DB::table('spectrum_loan_out')->where('object_id', $objectId)->orderByDesc('id')->get() as $l) {
            $loans[$l->id] = trim(($l->loan_number ?? '') ?: ('#'.$l->id));
        }
        $vals = [];
        foreach (DB::table('spectrum_valuation')->where('object_id', $objectId)->orderByDesc('valuation_date')->get() as $v) {
            $vals[$v->id] = $v->valuation_date.' - '.($v->valuation_currency ?: 'ZAR').' '.number_format((float) $v->valuation_amount, 2);
        }

        return ['loan_out' => $loans, 'valuation' => $vals];
    }

    // ------------------------------------------------------------------
    // Starting one record from another
    // ------------------------------------------------------------------

    /** Records this form can start from, as [id, label, meta, summary], newest first. */
    public static function sourceOptions(string $type, int $objectId): array
    {
        $from = self::form($type)['from'] ?? null;

        return $from ? self::{$from['options']}($objectId) : [];
    }

    /** The form filled in from one of this object's source records; null when it is not this object's. */
    public static function prefillFrom(string $type, int $objectId, int $sourceId): ?array
    {
        $from = self::form($type)['from'] ?? null;

        return $from ? self::{$from['prefill']}($objectId, $sourceId) : null;
    }

    /** Condition checks of this object that recommend a treatment (#240). */
    public static function conditionRecommendations(int $objectId): array
    {
        $rows = DB::table('spectrum_condition_check')
            ->where('object_id', $objectId)
            ->where(function ($q) {
                $q->whereRaw("TRIM(COALESCE(recommended_treatment, '')) <> ''")
                    ->orWhereRaw("TRIM(COALESCE(recommendations, '')) <> ''");
            })
            ->orderByDesc('check_date')->orderByDesc('id')->get();

        return array_map(fn ($c) => [
            'id' => (int) $c->id,
            'label' => self::conditionLabel($c),
            'meta' => trim(substr((string) $c->check_date, 0, 10).($c->treatment_priority ? ' - Priority: '.$c->treatment_priority : '')),
            'summary' => (string) ($c->recommended_treatment ?: $c->recommendations),
        ], $rows->all());
    }

    /** How a condition check is named on screen and in a treatment's Condition report field. */
    public static function conditionLabel(object $check): string
    {
        $ref = trim((string) ($check->condition_reference ?? '') ?: (string) ($check->condition_check_reference ?? ''));

        return mb_substr('' !== $ref ? $ref : 'Condition check '.substr((string) $check->check_date, 0, 10), 0, 100);
    }

    public static function fromConditionCheck(int $objectId, int $checkId): ?array
    {
        $c = DB::table('spectrum_condition_check')->where('object_id', $objectId)->where('id', $checkId)->first();

        return $c ? self::conservationPrefill($c) : null;
    }

    /**
     * A conservation form from a condition check: the condition found, the recommended
     * treatment and its priority, and which check it came from. Nothing is saved.
     */
    public static function conservationPrefill(object $c): array
    {
        $condition = trim((string) (($c->overall_condition ?? '') ?: ($c->condition_rating ?? '')));
        $note = trim((string) (($c->condition_note ?? '') ?: ($c->condition_description ?? '') ?: ($c->condition_notes ?? '')));
        $proposal = trim((string) (($c->recommended_treatment ?? '') ?: ($c->recommendations ?? '')));
        if ('' !== trim((string) ($c->treatment_priority ?? ''))) {
            $proposal = trim($proposal."\n\nPriority: ".trim((string) $c->treatment_priority));
        }

        return [
            'report_reference' => self::conditionLabel($c),
            'condition_before' => trim($condition.('' !== $condition && '' !== $note ? ' - ' : '').$note),
            'treatment_proposal' => $proposal,
            'workflow_state' => 'proposed',
        ];
    }

    /** Collections reviews of this object that recommend deaccession (#244). */
    public static function reviewsRecommendingDeaccession(int $objectId): array
    {
        $rows = DB::table('spectrum_collections_review')->where('object_id', $objectId)
            ->where('recommended_action', 'deaccession')
            ->orderByDesc('review_date')->orderByDesc('id')->get();

        return array_map(fn ($r) => [
            'id' => (int) $r->id,
            'label' => (string) ($r->review_reference ?: 'Review '.$r->review_date),
            'meta' => trim($r->review_date.' - '.$r->reviewer.(null !== $r->total_score ? ' - Score '.$r->total_score : '')),
            'summary' => (string) $r->rationale,
        ], $rows->all());
    }

    public static function fromReview(int $objectId, int $reviewId): ?array
    {
        $r = DB::table('spectrum_collections_review')->where('object_id', $objectId)->where('id', $reviewId)->first();

        return $r ? self::deaccessionPrefill($r) : null;
    }

    /** A deaccession form from a collections review: why, when proposed, and which review. */
    public static function deaccessionPrefill(object $r): array
    {
        $head = sprintf('Collections review %s (%s, %s%s): recommended deaccession.',
            $r->review_reference ?: '', $r->review_date, $r->reviewer, null !== ($r->total_score ?? null) ? ', score '.$r->total_score : '');

        return [
            'proposal_date' => (string) $r->review_date,
            'deaccession_reason' => trim(preg_replace('/\s+\(/', ' (', $head)."\n\n".trim((string) ($r->rationale ?? ''))),
            'workflow_state' => 'proposed',
        ];
    }

    // ------------------------------------------------------------------
    // Dashboard
    // ------------------------------------------------------------------

    /**
     * Insurance and indemnity due for renewal (#239), for the dashboard: policies whose renewal
     * date (or, without one, cover end) is past or within $days days, soonest first. A policy
     * replaced by a later one for the same object and cover type is left out. $repoId limits it
     * to one repository, counting objects that take theirs from a parent.
     *
     * ponytail: the window is a fixed 60 days; make it a setting if institutions ask.
     */
    public static function insuranceRenewals(?int $repoId = null, int $days = 60, string $culture = 'en'): array
    {
        $due = 'COALESCE(p.renewal_date, p.cover_end)';
        $q = DB::table('spectrum_insurance_policy as p')
            ->join('information_object as io', 'io.id', '=', 'p.object_id')
            ->leftJoin('slug as s', 's.object_id', '=', 'p.object_id');
        self::joinTitle($q, 'p.object_id', $culture);
        $q->whereRaw("{$due} IS NOT NULL AND {$due} <= DATE_ADD(CURDATE(), INTERVAL ? DAY)", [$days])
            ->whereNotExists(function ($n) {
                $n->select(DB::raw(1))->from('spectrum_insurance_policy as later')
                    ->whereColumn('later.object_id', 'p.object_id')
                    ->whereColumn('later.cover_type', 'p.cover_type')
                    ->whereColumn('later.cover_start', '>', 'p.cover_start');
            })
            ->selectRaw("p.id, p.object_id, p.cover_type, p.policy_number, p.insurer, p.indemnity_scheme, {$due} AS due_date, DATEDIFF({$due}, CURDATE()) AS days_left, s.slug, COALESCE(t.title, t0.title) AS title")
            ->orderByRaw("{$due} ASC")->orderBy('p.id');
        self::inRepository($q, $repoId);

        return $q->limit(50)->get()->all();
    }

    // ------------------------------------------------------------------
    // Lists across the collection
    // ------------------------------------------------------------------

    /**
     * Salvage records for the printable emergency list (#241): by location, then priority.
     * Only the latest salvage record of each object counts.
     */
    public static function salvageList(?int $repoId = null, string $culture = 'en'): array
    {
        $q = DB::table('spectrum_emergency_salvage as e')
            ->join('information_object as io', 'io.id', '=', 'e.object_id')
            ->leftJoin('slug as s', 's.object_id', '=', 'e.object_id');
        self::joinTitle($q, 'e.object_id', $culture);
        $q->whereNotExists(function ($n) {
            $n->select(DB::raw(1))->from('spectrum_emergency_salvage as newer')
                ->whereColumn('newer.object_id', 'e.object_id')->whereColumn('newer.id', '>', 'e.id');
        })
            ->select('e.*', 'io.identifier', 's.slug', DB::raw('COALESCE(t.title, t0.title) AS title'))
            ->orderBy('e.location')->orderBy('e.salvage_priority')->orderBy('io.identifier');
        self::inRepository($q, $repoId);

        $byLocation = [];
        foreach ($q->get() as $row) {
            $byLocation[trim((string) $row->location) ?: '-'][] = $row;
        }

        return $byLocation;
    }

    /** Emergency contacts for the printable plan (#241), in the order set. */
    public static function emergencyContacts(): array
    {
        return DB::table('spectrum_emergency_contact')->orderBy('sort_order')->orderBy('name')->get()->all();
    }

    /** Returns the label of the field to fix, or null when the contact was added. */
    public static function addEmergencyContact(array $in, ?int $userId): ?string
    {
        $v = [];
        foreach (['name' => [255, 'Name'], 'role' => [255, 'Role'], 'organisation' => [255, 'Organisation'], 'phone' => [50, 'Phone'],
            'alt_phone' => [50, 'Other phone'], 'email' => [255, 'Email'], 'contact_note' => [65535, 'Note']] as $k => [$max, $label]) {
            $v[$k] = trim((string) ($in[$k] ?? ''));
            if (mb_strlen($v[$k]) > $max) {
                return $label;
            }
            $v[$k] = '' === $v[$k] ? null : $v[$k];
        }
        if (null === $v['name']) {
            return 'Name';
        }
        if (null === $v['phone'] && null === $v['email']) {
            return 'Phone';
        }
        if (null !== $v['email'] && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            return 'Email';
        }
        $v['sort_order'] = is_numeric($in['sort_order'] ?? null) ? (int) $in['sort_order'] : 100;
        $v['created_by'] = $userId;
        $v['created_at'] = date('Y-m-d H:i:s');
        DB::table('spectrum_emergency_contact')->insert($v);

        return null;
    }

    public static function deleteEmergencyContact(int $id): void
    {
        DB::table('spectrum_emergency_contact')->where('id', $id)->delete();
    }

    /** Open documentation plan items across the collection (#243): overdue and high first. */
    public static function documentationBacklog(?int $repoId = null, string $culture = 'en'): array
    {
        $q = DB::table('spectrum_documentation_plan as d')
            ->join('information_object as io', 'io.id', '=', 'd.object_id')
            ->leftJoin('slug as s', 's.object_id', '=', 'd.object_id');
        self::joinTitle($q, 'd.object_id', $culture);
        $q->whereIn('d.status', ['open', 'in_progress'])
            ->select('d.*', 'io.identifier', 's.slug', DB::raw('COALESCE(t.title, t0.title) AS title'),
                DB::raw('(d.target_date IS NOT NULL AND d.target_date < CURDATE()) AS overdue'))
            ->orderByRaw("FIELD(d.priority, 'high', 'medium', 'low')")
            ->orderByRaw('d.target_date IS NULL, d.target_date')->orderBy('d.id');
        self::inRepository($q, $repoId);

        return $q->limit(500)->get()->all();
    }

    private static function joinTitle($q, string $objectColumn, string $culture): void
    {
        $q->leftJoin('information_object_i18n as t', function ($j) use ($objectColumn, $culture) {
            $j->on('t.id', '=', $objectColumn)->where('t.culture', '=', $culture);
        })->leftJoin('information_object_i18n as t0', function ($j) use ($objectColumn) {
            $j->on('t0.id', '=', $objectColumn)->on('t0.culture', '=', 'io.source_culture');
        });
    }

    /** Limits a query on `io` to one repository, through the nested set. */
    private static function inRepository($q, ?int $repoId): void
    {
        if ($repoId) {
            $q->whereExists(function ($e) use ($repoId) {
                $e->select(DB::raw(1))->from('information_object as a')
                    ->whereColumn('a.lft', '<=', 'io.lft')->whereColumn('a.rgt', '>=', 'io.rgt')
                    ->where('a.repository_id', $repoId);
            });
        }
    }

    // ------------------------------------------------------------------
    // Inventory rounds (#246)
    // ------------------------------------------------------------------

    public static function inventoryRounds(): array
    {
        return DB::table('spectrum_inventory_round as r')
            ->select('r.*',
                DB::raw("(SELECT COUNT(*) FROM spectrum_inventory_check c WHERE c.round_id = r.id AND c.result = 'found') AS found_count"),
                DB::raw("(SELECT COUNT(*) FROM spectrum_inventory_check c WHERE c.round_id = r.id AND c.result = 'not_found') AS not_found_count"))
            ->orderByRaw("r.status = 'open' DESC")->orderByDesc('r.started_on')->orderByDesc('r.id')
            ->get()->all();
    }

    /** Returns [error, roundId]. */
    public static function createInventoryRound(array $in, ?int $userId): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        $start = trim((string) ($in['started_on'] ?? '')) ?: date('Y-m-d');
        $d = \DateTime::createFromFormat('Y-m-d', $start);
        if ('' === $name || mb_strlen($name) > 255) {
            return ['Name', null];
        }
        if (!$d || $d->format('Y-m-d') !== $start) {
            return ['Started on', null];
        }

        return [null, (int) DB::table('spectrum_inventory_round')->insertGetId([
            'name' => $name,
            'scope' => mb_substr(trim((string) ($in['scope'] ?? '')), 0, 255) ?: null,
            'started_on' => $start,
            'status' => 'open',
            'round_note' => trim((string) ($in['round_note'] ?? '')) ?: null,
            'created_by' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
        ])];
    }

    /**
     * Descriptions a scanned or typed code names: the object number (identifier), an item
     * barcode recorded with its physical location, or the slug, as the storage scan reads them.
     */
    public static function resolveCode(string $code): array
    {
        $code = trim($code);
        if ('' === $code) {
            return [];
        }
        $ids = DB::table('information_object')->where('identifier', $code)->limit(20)->pluck('id')->all();
        if (DB::getSchemaBuilder()->hasTable('information_object_physical_location')) {
            $ids = array_merge($ids, DB::table('information_object_physical_location')->where('barcode', $code)->limit(20)->pluck('information_object_id')->all());
        }
        $ids = array_merge($ids, DB::table('slug')->join('information_object', 'information_object.id', '=', 'slug.object_id')
            ->where('slug.slug', $code)->pluck('slug.object_id')->all());

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Record an object found or not found in an open round; a later check in the same round replaces it. */
    public static function recordInventoryCheck(int $roundId, int $objectId, string $result, ?string $location, ?string $note, ?int $userId): void
    {
        $round = DB::table('spectrum_inventory_round')->where('id', $roundId)->first();
        if (!$round || 'open' !== $round->status || !in_array($result, ['found', 'not_found'], true)) {
            throw new \InvalidArgumentException('round not open or result unknown');
        }
        DB::table('spectrum_inventory_check')->updateOrInsert(
            ['round_id' => $roundId, 'object_id' => $objectId],
            [
                'result' => $result,
                'location_found' => mb_substr(trim((string) $location), 0, 255) ?: null,
                'check_note' => trim((string) $note) ?: null,
                'checked_at' => date('Y-m-d H:i:s'),
                'checked_by' => $userId,
            ]
        );
        self::logHistory('inventory_control', $objectId, 'found' === $result ? 'inventory_found' : 'inventory_not_found',
            ('found' === $result ? 'Found' : 'Not found').' in inventory round '.$round->name, $userId, ['round_id' => $roundId]);
    }

    public static function inventoryChecks(int $roundId, string $culture = 'en'): array
    {
        $q = DB::table('spectrum_inventory_check as c')
            ->join('information_object as io', 'io.id', '=', 'c.object_id')
            ->leftJoin('slug as s', 's.object_id', '=', 'c.object_id');
        self::joinTitle($q, 'c.object_id', $culture);

        return $q->where('c.round_id', $roundId)
            ->select('c.*', 'io.identifier', 's.slug', DB::raw('COALESCE(t.title, t0.title) AS title'))
            ->orderByRaw("c.result = 'not_found' DESC")->orderByDesc('c.checked_at')->orderByDesc('c.id')
            ->get()->all();
    }

    /** Objects whose latest inventory check, in any round, was "not found". */
    public static function inventoryNotFound(?int $repoId = null, string $culture = 'en'): array
    {
        $q = DB::table('spectrum_inventory_check as c')
            ->join('spectrum_inventory_round as r', 'r.id', '=', 'c.round_id')
            ->join('information_object as io', 'io.id', '=', 'c.object_id')
            ->leftJoin('slug as s', 's.object_id', '=', 'c.object_id');
        self::joinTitle($q, 'c.object_id', $culture);
        $q->where('c.result', 'not_found')
            ->whereNotExists(function ($n) {
                $n->select(DB::raw(1))->from('spectrum_inventory_check as later')
                    ->whereColumn('later.object_id', 'c.object_id')
                    ->where(function ($w) {
                        $w->whereColumn('later.checked_at', '>', 'c.checked_at')
                            ->orWhere(function ($x) {
                                $x->whereColumn('later.checked_at', '=', 'c.checked_at')->whereColumn('later.id', '>', 'c.id');
                            });
                    });
            })
            ->select('c.*', 'r.name as round_name', 'io.identifier', 's.slug', DB::raw('COALESCE(t.title, t0.title) AS title'))
            ->orderByDesc('c.checked_at');
        self::inRepository($q, $repoId);

        return $q->limit(500)->get()->all();
    }

    // ------------------------------------------------------------------
    // Checking and saving
    // ------------------------------------------------------------------

    /**
     * Log an event in spectrum_workflow_history, the history every procedure screen reads (the
     * procedure page's Activity History, the object page, the dashboard and the export). A
     * record save does not move the workflow, so both states are the current one.
     */
    public static function logHistory(string $type, int $objectId, string $key, string $note, ?int $userId, array $meta = []): void
    {
        $state = DB::table('spectrum_workflow_state')->where('procedure_type', $type)->where('record_id', $objectId)->value('current_state');
        if (null === $state) {
            $config = DB::table('spectrum_workflow_config')->where('procedure_type', $type)->where('is_active', 1)->value('config_json');
            $state = (json_decode((string) $config, true) ?: [])['initial_state'] ?? 'pending';
        }
        DB::table('spectrum_workflow_history')->insert([
            'procedure_type' => $type,
            'record_id' => $objectId,
            'from_state' => $state,
            'to_state' => $state,
            'transition_key' => $key,
            'user_id' => $userId,
            'note' => mb_substr($note, 0, 1000),
            'metadata' => $meta ? json_encode($meta) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Longest value each text column of a table takes, so an over-long entry is refused with
     * its field named instead of failing the save.
     */
    private static function textLimits(string $table): array
    {
        static $cache = [];
        if (!isset($cache[$table])) {
            $cache[$table] = [];
            foreach (DB::select('SELECT column_name AS c, character_maximum_length AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?', [$table]) as $row) {
                if (null !== $row->n) {
                    $cache[$table][$row->c] = (int) $row->n;
                }
            }
        }

        return $cache[$table];
    }

    /**
     * Check one form's input. Returns [errors, values]: errors are the labels of fields left
     * empty when required, or holding something that does not parse, is not on the list, is
     * not this object's, or is longer than its column. No database.
     */
    public static function validate(array $f, array $input, array $links = [], array $limits = []): array
    {
        $values = [];
        $errors = [];

        foreach ($f['fields'] as $name => $spec) {
            [$label, $kind] = $spec;
            $required = 'required' === ($spec[2] ?? '');
            $raw = trim((string) ($input[$name] ?? ''));

            if ('' === $raw) {
                if ($required) {
                    $errors[] = $label;
                }
                $values[$name] = null;

                continue;
            }

            switch ($kind) {
                case 'text':
                case 'textarea':
                    if (isset($limits[$name]) && mb_strlen($raw) > $limits[$name]) {
                        $errors[] = $label;

                        continue 2;
                    }
                    break;
                case 'date':
                    $d = \DateTime::createFromFormat('Y-m-d', $raw);
                    if (!$d || $d->format('Y-m-d') !== $raw) {
                        $errors[] = $label;

                        continue 2;
                    }
                    break;
                case 'decimal':
                    $raw = str_replace([' ', ','], ['', '.'], $raw);
                    if (!is_numeric($raw)) {
                        $errors[] = $label;

                        continue 2;
                    }
                    break;
                case 'select':
                    if (!array_key_exists($raw, $spec[3])) {
                        $errors[] = $label;

                        continue 2;
                    }
                    break;
                case 'loan_out':
                case 'valuation':
                    // Only this object's own loans and valuations can be linked.
                    if (!array_key_exists((int) $raw, $links[$kind] ?? [])) {
                        $errors[] = $label;

                        continue 2;
                    }
                    $raw = (int) $raw;
                    break;
            }
            $values[$name] = $raw;
        }

        // Totals (a review's score): the sum of the parts given, or nothing if none was.
        foreach ($f['sum'] ?? [] as $column => $parts) {
            $given = array_filter(array_map(fn ($p) => $values[$p] ?? null, $parts), fn ($v) => null !== $v);
            $values[$column] = $given ? array_sum(array_map('intval', $given)) : null;
        }

        return [$errors, $values];
    }

    /**
     * Check and save one record. Returns [errors, id]; nothing is written when there are errors.
     */
    public static function save(string $type, int $objectId, array $input, ?int $id, ?int $userId): array
    {
        $f = self::form($type);
        [$errors, $values] = self::validate($f, $input, self::linkOptions($objectId), self::textLimits($f['table']));
        if ($errors) {
            return [$errors, null];
        }

        // A number field left blank gets one, as object entry does: PREFIX-date-object.
        if ($f['number'] && empty($values[$f['number'][0]])) {
            $values[$f['number'][0]] = $f['number'][1].'-'.date('Ymd').'-'.$objectId;
        }

        $now = date('Y-m-d H:i:s');
        if ($id) {
            if (!empty($f['updated'])) {
                $values['updated_by'] = $userId;
                $values['updated_at'] = $now;
            }
            DB::table($f['table'])->where('object_id', $objectId)->where('id', $id)->update($values);
            $action = 'updated';
        } else {
            $values['object_id'] = $objectId;
            $values['created_by'] = $userId;
            $values['created_at'] = $now;
            $id = (int) DB::table($f['table'])->insertGetId($values);
            $action = 'created';
        }

        $number = $f['number'] ? (string) DB::table($f['table'])->where('id', $id)->value($f['number'][0]) : '';
        self::logHistory($type, $objectId, 'record_'.$action, trim($f['title'].' record '.$number).' '.$action, $userId,
            ['record_table' => $f['table'], 'record_id' => $id]);

        return [[], $id];
    }
}
