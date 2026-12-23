<?php

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Procedure record forms (23 Dec 2026): object exit (#245), conservation treatment (#240),
 * loss and damage (#242), insurance and indemnity (#239).
 *
 * One screen serves all four; what differs is the table and the fields, listed here.
 * Each record belongs to one description (object_id) and is written to the
 * procedure history when it is created or changed.
 */
class SpectrumProcedureRecordService
{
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

    /**
     * Check and save one record. Returns [errors, id]; errors are field labels left empty
     * or values that do not parse. Nothing is written when there are errors.
     */
    /**
     * Condition checks of this object that recommend a treatment, newest first (#240).
     */
    public static function conditionRecommendations(int $objectId): array
    {
        return DB::table('spectrum_condition_check')
            ->where('object_id', $objectId)
            ->where(function ($q) {
                $q->whereRaw("TRIM(COALESCE(recommended_treatment, '')) <> ''")
                    ->orWhereRaw("TRIM(COALESCE(recommendations, '')) <> ''");
            })
            ->orderByDesc('check_date')->orderByDesc('id')
            ->get()->all();
    }

    /**
     * How a condition check is named on screen and in a treatment's Condition report field.
     */
    public static function conditionLabel(object $check): string
    {
        $ref = trim((string) ($check->condition_reference ?: $check->condition_check_reference ?: ''));

        return mb_substr('' !== $ref ? $ref : 'Condition check '.substr((string) $check->check_date, 0, 10), 0, 100);
    }

    /**
     * A conservation form filled in from one of this object's condition checks: the condition
     * found, the recommended treatment and its priority, and which check it came from.
     * Nothing is saved; the conservator completes and saves the form. Null when the check is
     * not this object's.
     */
    public static function fromConditionCheck(int $objectId, int $checkId): ?array
    {
        $c = DB::table('spectrum_condition_check')->where('object_id', $objectId)->where('id', $checkId)->first();
        if (!$c) {
            return null;
        }
        $condition = trim((string) ($c->overall_condition ?: $c->condition_rating ?: ''));
        $note = trim((string) ($c->condition_note ?: $c->condition_description ?: $c->condition_notes ?: ''));
        $proposal = trim((string) ($c->recommended_treatment ?: $c->recommendations ?: ''));
        if (trim((string) $c->treatment_priority) !== '') {
            $proposal = trim($proposal."\n\nPriority: ".trim((string) $c->treatment_priority));
        }

        return [
            'report_reference' => self::conditionLabel($c),
            'condition_before' => trim($condition.('' !== $condition && '' !== $note ? ' - ' : '').$note),
            'treatment_proposal' => $proposal,
            'workflow_state' => 'proposed',
        ];
    }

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
            ->leftJoin('slug as s', 's.object_id', '=', 'p.object_id')
            ->leftJoin('information_object_i18n as t', function ($j) use ($culture) {
                $j->on('t.id', '=', 'p.object_id')->where('t.culture', '=', $culture);
            })
            ->leftJoin('information_object_i18n as t0', function ($j) {
                $j->on('t0.id', '=', 'p.object_id')->on('t0.culture', '=', 'io.source_culture');
            })
            ->whereRaw("{$due} IS NOT NULL AND {$due} <= DATE_ADD(CURDATE(), INTERVAL ? DAY)", [$days])
            ->whereNotExists(function ($n) {
                $n->select(DB::raw(1))->from('spectrum_insurance_policy as later')
                    ->whereColumn('later.object_id', 'p.object_id')
                    ->whereColumn('later.cover_type', 'p.cover_type')
                    ->whereColumn('later.cover_start', '>', 'p.cover_start');
            })
            ->selectRaw("p.id, p.object_id, p.cover_type, p.policy_number, p.insurer, p.indemnity_scheme, {$due} AS due_date, DATEDIFF({$due}, CURDATE()) AS days_left, s.slug, COALESCE(t.title, t0.title) AS title")
            ->orderByRaw("{$due} ASC")->orderBy('p.id');
        if ($repoId) {
            $q->whereExists(function ($e) use ($repoId) {
                $e->select(DB::raw(1))->from('information_object as a')
                    ->whereColumn('a.lft', '<=', 'io.lft')->whereColumn('a.rgt', '>=', 'io.rgt')
                    ->where('a.repository_id', $repoId);
            });
        }

        return $q->limit(50)->get()->all();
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

    public static function save(string $type, int $objectId, array $input, ?int $id, ?int $userId): array
    {
        $f = self::form($type);
        $links = self::linkOptions($objectId);
        $limits = self::textLimits($f['table']);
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
                    if (!array_key_exists((int) $raw, $links[$kind])) {
                        $errors[] = $label;

                        continue 2;
                    }
                    $raw = (int) $raw;
                    break;
            }
            $values[$name] = $raw;
        }

        if ($errors) {
            return [$errors, null];
        }

        // A number field left blank gets one, as object entry does: PREFIX-date-object.
        if ($f['number'] && empty($values[$f['number'][0]])) {
            $values[$f['number'][0]] = $f['number'][1].'-'.date('Ymd').'-'.$objectId;
        }

        $now = date('Y-m-d H:i:s');
        if ($id) {
            if (in_array($f['table'], ['spectrum_loss_damage', 'spectrum_insurance_policy', 'spectrum_conservation'], true)) {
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

        // Logged in spectrum_workflow_history, the history every procedure screen reads (the
        // procedure page's Activity History, the object page, the dashboard and the export).
        // A save does not move the workflow, so both states are the current one.
        $state = DB::table('spectrum_workflow_state')->where('procedure_type', $type)->where('record_id', $objectId)->value('current_state');
        if (null === $state) {
            $config = DB::table('spectrum_workflow_config')->where('procedure_type', $type)->where('is_active', 1)->value('config_json');
            $state = (json_decode((string) $config, true) ?: [])['initial_state'] ?? 'pending';
        }
        $number = $f['number'] ? (string) DB::table($f['table'])->where('id', $id)->value($f['number'][0]) : '';
        DB::table('spectrum_workflow_history')->insert([
            'procedure_type' => $type,
            'record_id' => $objectId,
            'from_state' => $state,
            'to_state' => $state,
            'transition_key' => 'record_'.$action,
            'user_id' => $userId,
            'note' => trim($f['title'].' record '.$number).' '.$action,
            'metadata' => json_encode(['record_table' => $f['table'], 'record_id' => $id]),
            'created_at' => $now,
        ]);

        return [[], $id];
    }
}
