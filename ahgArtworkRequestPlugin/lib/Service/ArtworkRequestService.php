<?php

namespace AhgArtworkRequest\Service;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Artwork placement requests.
 *
 * The shape is deliberately small. A request is captured, the people
 * responsible are told, availability is reported, and whatever was decided is
 * written down. The decision itself is a conversation between people; this
 * records it rather than running it.
 */
class ArtworkRequestService
{
    /**
     * Availability for one work over a date range.
     *
     * Three sources have to agree before a work is free, and only the first was
     * already checked anywhere:
     *
     *   ahgLoanPlugin        the work is out on an institutional loan
     *   artwork_request      someone else has already asked for it
     *   exhibition checklist it is committed to a show
     *
     * ahgLoanPlugin's LoanCalendarService::getObjectAvailability() covers the
     * first and is used when the plugin is present. It cannot see the other two,
     * which is why this exists rather than calling straight through to it.
     *
     * Returns a list of clashes, empty when the work is free. Never throws on a
     * missing optional plugin: a site without loans still gets a useful answer.
     */
    public static function findConflicts(int $objectId, string $from, string $to, ?int $ignoreRequestId = null): array
    {
        $conflicts = [];

        // Other placement requests, live ones only. A declined or returned
        // request holds nothing.
        $query = DB::table('artwork_request_object as aro')
            ->join('artwork_request as ar', 'ar.id', '=', 'aro.request_id')
            ->where('aro.information_object_id', $objectId)
            ->whereIn('ar.status', ['submitted', 'approved', 'fulfilled'])
            ->whereIn('aro.status', ['requested', 'approved', 'issued'])
            // Overlap: starts before the other ends, and ends after it starts.
            ->where('ar.requested_from', '<=', $to)
            ->where('ar.requested_to', '>=', $from);

        if ($ignoreRequestId) {
            $query->where('ar.id', '!=', $ignoreRequestId);
        }

        foreach ($query->select('ar.id', 'ar.request_number', 'ar.requester_name', 'ar.requested_from', 'ar.requested_to', 'ar.status')->get() as $row) {
            $conflicts[] = [
                'source' => 'request',
                'reference' => $row->request_number,
                'who' => $row->requester_name,
                'from' => $row->requested_from,
                'to' => $row->requested_to,
                'detail' => sprintf('Requested by %s (%s)', $row->requester_name ?: 'unknown', $row->status),
            ];
        }

        // Institutional loans, when ahgLoanPlugin is installed. Each optional
        // source is fenced off: another plugin's schema drifting must cost this
        // check one source, never take down the request form or its submit.
        try {
            if (self::hasTable('ahg_loan_object') && self::hasTable('ahg_loan')) {
                $loans = DB::table('ahg_loan_object as lo')
                    ->join('ahg_loan as l', 'l.id', '=', 'lo.loan_id')
                    ->where('lo.information_object_id', $objectId)
                    ->whereNotIn('l.status', ['cancelled', 'completed', 'returned'])
                    ->where('l.start_date', '<=', $to)
                    ->where('l.end_date', '>=', $from)
                    ->select('l.loan_number', 'l.partner_institution', 'l.start_date', 'l.end_date')
                    ->get();

                foreach ($loans as $row) {
                    $conflicts[] = [
                        'source' => 'loan',
                        'reference' => $row->loan_number,
                        'who' => $row->partner_institution,
                        'from' => $row->start_date,
                        'to' => $row->end_date,
                        'detail' => 'On loan to '.$row->partner_institution,
                    ];
                }
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }

        // Exhibition commitments, when ahgExhibitionPlugin is installed. The
        // exhibition table carries opening_date / closing_date (it never had
        // start_date / end_date, which made every submit fail with an unknown
        // column). A work's own display dates win where the checklist sets them,
        // and an actual closing date beats the planned one.
        try {
            if (self::hasTable('exhibition_object') && self::hasTable('exhibition')) {
                $shows = DB::table('exhibition_object as eo')
                    ->join('exhibition as e', 'e.id', '=', 'eo.exhibition_id')
                    ->where('eo.information_object_id', $objectId)
                    ->where(function ($q) {
                        $q->whereNull('e.status')->orWhere('e.status', '!=', 'canceled');
                    })
                    ->where(function ($q) {
                        $q->whereNull('eo.status')->orWhereNotIn('eo.status', ['removed', 'returned']);
                    })
                    ->whereRaw('COALESCE(eo.display_start_date, e.opening_date) <= ?', [$to])
                    ->whereRaw('COALESCE(eo.display_end_date, e.actual_closing_date, e.closing_date) >= ?', [$from])
                    ->selectRaw('e.title, COALESCE(eo.display_start_date, e.opening_date) as start_date, '
                        .'COALESCE(eo.display_end_date, e.actual_closing_date, e.closing_date) as end_date')
                    ->get();

                foreach ($shows as $row) {
                    $conflicts[] = [
                        'source' => 'exhibition',
                        'reference' => $row->title,
                        'who' => $row->title,
                        'from' => $row->start_date,
                        'to' => $row->end_date,
                        'detail' => 'Committed to exhibition: '.$row->title,
                    ];
                }
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }

        return $conflicts;
    }

    /**
     * Create a request and, if it is being submitted, tell the approvers.
     *
     * The request row, its works and its first log entry are written in one
     * transaction. They used to be separate writes, so a failure part-way (the
     * conflict check once threw on every submit) left a submitted request with
     * no works on it - one nobody could approve and nobody had asked for in that
     * form. Approvers are told only after the commit, so nobody is mailed about
     * a request that was rolled back.
     *
     * @param array $objectIds AtoM information object ids
     *
     * @throws \InvalidArgumentException when no usable work id is given
     */
    public static function create(array $data, array $objectIds, bool $submit = true): int
    {
        $objectIds = array_values(array_unique(array_filter(array_map('intval', $objectIds), static fn ($id) => $id > 0)));

        if (!$objectIds) {
            throw new \InvalidArgumentException('A request needs at least one work.');
        }

        // The number is the year's highest plus one. Two requests saved at the
        // same moment can both read the same highest number; the unique key
        // refuses the second, and it simply tries again with the next number.
        for ($attempt = 1; ; ++$attempt) {
            try {
                $requestId = self::insertRequest($data, $objectIds, $submit);

                break;
            } catch (\Illuminate\Database\QueryException $e) {
                $duplicate = '23000' === (string) $e->getCode() && false !== stripos($e->getMessage(), 'uq_artwork_request_number');
                if (!$duplicate || $attempt >= 5) {
                    throw $e;
                }
            }
        }

        if ($submit) {
            self::notifyApprovers($requestId);
        }

        return $requestId;
    }

    /**
     * Whether a user is an active approver, for any department.
     *
     * Approvers see every request in the queue, so seeing one in full is no
     * wider than what the queue already shows them.
     */
    public static function isApprover(?int $userId): bool
    {
        if (!$userId) {
            return false;
        }

        try {
            return DB::table('artwork_request_approver')
                ->where('user_id', $userId)
                ->where('active', 1)
                ->exists();
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);

            return false;
        }
    }

    /**
     * Clashes as a requester may see them: busy, and when.
     *
     * Another person's request names them, its number and its status; none of
     * that is the asker's business, and with sequential ids it was a way to
     * learn who has asked for what. The dates are enough to pick other dates.
     */
    public static function redactConflicts(array $conflicts): array
    {
        return array_map(static fn ($c) => [
            'from' => $c['from'] ?? null,
            'to' => $c['to'] ?? null,
            'detail' => sprintf('Not available %s to %s', $c['from'] ?? '?', $c['to'] ?? '?'),
        ], $conflicts);
    }

    /**
     * Record a decision.
     *
     * Per work rather than per request, because a curator routinely approves two
     * of the three works asked for. $decisions maps artwork_request_object id to
     * 'approved' or 'declined'.
     */
    public static function decide(int $requestId, array $decisions, ?string $notes, ?int $reviewerId, string $channel = 'system'): bool
    {
        $request = self::get($requestId);

        if (!$request) {
            return false;
        }

        foreach ($decisions as $objectRowId => $decision) {
            if (!in_array($decision, ['approved', 'declined'], true)) {
                continue;
            }

            DB::table('artwork_request_object')
                ->where('id', (int) $objectRowId)
                ->where('request_id', $requestId)
                ->update(['status' => $decision, 'updated_at' => date('Y-m-d H:i:s')]);
        }

        // The request is approved if anything on it was.
        $anyApproved = DB::table('artwork_request_object')
            ->where('request_id', $requestId)
            ->where('status', 'approved')
            ->exists();

        DB::table('artwork_request')->where('id', $requestId)->update([
            'status' => $anyApproved ? 'approved' : 'declined',
            'reviewed_by' => $reviewerId,
            'reviewed_at' => date('Y-m-d H:i:s'),
            'review_notes' => $notes,
            'decision_channel' => 'offline' === $channel ? 'offline' : 'system',
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        self::log($requestId, $anyApproved ? 'approved' : 'declined', null, $notes, $reviewerId);
        self::notifyRequester($requestId, $anyApproved ? 'approved' : 'declined');

        return true;
    }

    /**
     * What is out, and what is late.
     *
     * The screen the programme lives or dies on. Works go out easily; they come
     * back when someone chases them, and nobody chases what they cannot see.
     */
    public static function placements(bool $overdueOnly = false): array
    {
        $query = DB::table('artwork_request_object as aro')
            ->join('artwork_request as ar', 'ar.id', '=', 'aro.request_id')
            ->whereIn('aro.status', ['approved', 'issued'])
            ->whereIn('ar.status', ['approved', 'fulfilled']);

        if ($overdueOnly) {
            $query->where('ar.requested_to', '<', date('Y-m-d'));
        }

        return $query->select(
            'aro.id', 'aro.object_title', 'aro.object_identifier', 'aro.status', 'aro.issued_at',
            'ar.request_number', 'ar.requester_name', 'ar.department',
            'ar.placement_building', 'ar.placement_room', 'ar.placement_occupant',
            'ar.requested_from', 'ar.requested_to'
        )->orderBy('ar.requested_to')->get()->all();
    }

    /**
     * Create a loan record from an approved request. #277
     *
     * A button, never automatic. Approving is a decision about whether a work may
     * hang somewhere; creating the loan is the moment it physically moves, and
     * those are not the same event. Deciding which work hangs in whose office is
     * a conversation between people, and software that insists on owning that
     * gets worked around within a term.
     *
     * Hands off to ahgLoanPlugin so the physical side is tracked where it belongs:
     * ahg_loan_object already carries pending -> approved -> prepared ->
     * dispatched -> received -> on_display -> packed -> returned, and
     * ahg_loan_condition_report gives the condition record at issue and at return.
     * For a work going into an uncontrolled office environment, that return
     * comparison is the point.
     *
     * partner_institution is NOT NULL on ahg_loan and an internal placement has no
     * partner, so the requester's department goes there rather than something
     * untrue. That is a compromise, and it is why artwork_request is a separate
     * table rather than a loan_type.
     *
     * @return int|null the loan id, or null when the plugin is absent or nothing was approved
     */
    public static function createLoan(int $requestId, ?int $actorId = null): ?int
    {
        if (!self::hasTable('ahg_loan') || !self::hasTable('ahg_loan_object')) {
            return null;
        }

        $request = self::get($requestId);

        if (!$request || $request->loan_id) {
            return null;
        }

        $approved = array_filter(
            self::objects($requestId),
            static fn ($w) => in_array($w->status, ['approved', 'issued'], true)
        );

        if (!$approved) {
            return null;
        }

        try {
            // The request number is already AR-YYYY-NNNN; prefixing it again
            // produced AR-AR-2026-0001. Reuse it so the loan and the request
            // are obviously the same thing.
            $number = (string) $request->request_number;

            $loanId = DB::table('ahg_loan')->insertGetId([
                'loan_number' => $number,
                'loan_type' => 'out',
                'sector' => 'gallery',
                'title' => 'Placement: '.trim(($request->placement_building ?? '').' '.($request->placement_room ?? '')),
                'description' => $request->justification,
                'purpose' => $request->purpose ?: 'office',
                // No partner on an internal placement; the department is the
                // nearest true thing.
                'partner_institution' => $request->department ?: 'Internal placement',
                'partner_contact_name' => $request->placement_occupant ?: $request->requester_name,
                'partner_contact_email' => $request->requester_email,
                'request_date' => $request->created_at,
                'start_date' => $request->requested_from,
                'end_date' => $request->requested_to,
                'status' => 'approved',
                'internal_approver_id' => $request->reviewed_by,
                'approved_date' => $request->reviewed_at,
                'notes' => 'Created from artwork placement request '.$request->request_number,
                'created_by' => $actorId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            foreach ($approved as $work) {
                DB::table('ahg_loan_object')->insert([
                    'loan_id' => $loanId,
                    'information_object_id' => $work->information_object_id,
                    'object_title' => $work->object_title,
                    'object_identifier' => $work->object_identifier,
                    'status' => 'approved',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }

            DB::table('artwork_request')->where('id', $requestId)->update([
                'loan_id' => $loanId,
                'status' => 'fulfilled',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            self::log($requestId, 'issued', null, "Loan {$number} created with ".count($approved).' work(s)', $actorId);

            return $loanId;
        } catch (\Throwable $e) {
            // Say why. A handoff that fails silently leaves a request marked
            // approved with no loan and nobody aware of the gap.
            self::log($requestId, 'note', null, 'Could not create the loan record: '.$e->getMessage(), $actorId);

            return null;
        }
    }

    /**
     * Placements past their return date that have not been chased recently. #278
     *
     * This is the part that decides whether the programme works. Works go out
     * easily and come back when someone chases them, and nobody chases what they
     * cannot see. A register that is only correct when somebody remembers to open
     * it is a register of what left the building.
     *
     * @param int $everyDays do not chase the same request more often than this
     */
    public static function overdueNeedingReminder(int $everyDays = 7): array
    {
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$everyDays} days"));

        return DB::table('artwork_request as ar')
            ->join('artwork_request_object as aro', 'aro.request_id', '=', 'ar.id')
            ->whereIn('ar.status', ['approved', 'fulfilled'])
            ->whereIn('aro.status', ['approved', 'issued'])
            ->whereDate('ar.requested_to', '<', date('Y-m-d'))
            // Not chased since the cutoff. A reminder every run would train
            // people to ignore them, which is worse than not sending any.
            ->whereNotExists(function ($q) use ($cutoff) {
                $q->select(DB::raw(1))
                    ->from('artwork_request_log')
                    ->whereColumn('artwork_request_log.request_id', 'ar.id')
                    ->where('artwork_request_log.event', 'reminded')
                    ->where('artwork_request_log.created_at', '>=', $cutoff);
            })
            ->select('ar.id', 'ar.request_number', 'ar.requester_name', 'ar.requester_email',
                     'ar.department', 'ar.requested_to', 'ar.placement_building',
                     'ar.placement_room', 'ar.placement_occupant')
            ->distinct()
            ->orderBy('ar.requested_to')
            ->get()
            ->all();
    }

    /**
     * Send the overdue reminders and record that they went. #278
     *
     * Every send is logged as a `reminded` event, so the record shows what was
     * chased and when - which is the difference between a reminder system and a
     * mail loop nobody can audit.
     *
     * @return int how many were sent
     */
    public static function sendOverdueReminders(int $everyDays = 7): int
    {
        $sent = 0;

        foreach (self::overdueNeedingReminder($everyDays) as $r) {
            $days = (int) floor((time() - strtotime((string) $r->requested_to)) / 86400);

            $where = trim(($r->placement_building ?? '').' '.($r->placement_room ?? ''));
            $body = sprintf(
                "%s was due back on %s - %d day(s) ago.\n\nRequest: %s\nPlacement: %s\nWith: %s\n\n".
                "Please arrange its return, or ask the gallery to extend the placement.\n",
                $r->request_number,
                $r->requested_to,
                $days,
                $r->request_number,
                $where ?: 'not recorded',
                $r->placement_occupant ?: $r->requester_name
            );

            if ($r->requester_email) {
                self::sendEmail($r->requester_email, 'Artwork overdue: '.$r->request_number, $body);
            }

            foreach (self::approversFor($r->department) as $approver) {
                self::sendEmail($approver->email, 'Artwork overdue: '.$r->request_number, $body);
            }

            self::log((int) $r->id, 'reminded', null, "Overdue by {$days} day(s); reminder sent");
            ++$sent;
        }

        return $sent;
    }

    public static function get(int $id)
    {
        return DB::table('artwork_request')->where('id', $id)->first();
    }

    public static function objects(int $requestId): array
    {
        return DB::table('artwork_request_object')
            ->where('request_id', $requestId)
            ->orderBy('id')
            ->get()
            ->all();
    }

    public static function logEntries(int $requestId): array
    {
        return DB::table('artwork_request_log')
            ->where('request_id', $requestId)
            ->orderByDesc('created_at')
            ->get()
            ->all();
    }

    public static function log(int $requestId, string $event, ?string $actorName = null, ?string $detail = null, ?int $actorId = null): void
    {
        try {
            DB::table('artwork_request_log')->insert([
                'request_id' => $requestId,
                'event' => $event,
                'actor_user_id' => $actorId,
                'actor_name' => $actorName,
                'detail' => $detail,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // A log write must never take down the action it is recording.
        }
    }

    // ------------------------------------------------------------------ internals

    /**
     * Approvers for a request: the department queue plus the general one.
     *
     * A site that does not want departmental routing simply never sets a
     * department, and everyone sees everything.
     */
    protected static function approversFor(?string $department): array
    {
        $query = DB::table('artwork_request_approver as ara')
            ->join('user as u', 'ara.user_id', '=', 'u.id')
            ->where('ara.active', 1)
            ->where('ara.email_notifications', 1);

        if ($department) {
            $query->where(function ($q) use ($department) {
                $q->whereNull('ara.department')->orWhere('ara.department', $department);
            });
        }

        return $query->select('u.email', 'u.username')->get()->all();
    }

    protected static function notifyApprovers(int $requestId): void
    {
        $request = self::get($requestId);

        if (!$request) {
            return;
        }

        $works = self::objects($requestId);
        $titles = implode(', ', array_map(static fn ($w) => $w->object_title ?: ('#'.$w->information_object_id), $works));

        $body = sprintf(
            "%s has requested %d artwork(s) for placement.\n\n".
            "Request:  %s\nWorks:    %s\nPeriod:   %s to %s\nPlacement: %s %s %s\nPurpose:  %s\n\n%s\n",
            $request->requester_name ?: 'A member of staff',
            count($works),
            $request->request_number,
            $titles,
            $request->requested_from,
            $request->requested_to,
            $request->placement_building,
            $request->placement_room,
            $request->placement_occupant ? '('.$request->placement_occupant.')' : '',
            $request->purpose,
            $request->justification
        );

        foreach (self::approversFor($request->department) as $approver) {
            self::sendEmail($approver->email, 'Artwork request '.$request->request_number, $body);
        }
    }

    protected static function notifyRequester(int $requestId, string $outcome): void
    {
        $request = self::get($requestId);

        if (!$request || !$request->requester_email) {
            return;
        }

        $lines = [];

        foreach (self::objects($requestId) as $work) {
            $lines[] = sprintf('  %-50s %s', $work->object_title ?: '#'.$work->information_object_id, $work->status);
        }

        self::sendEmail(
            $request->requester_email,
            sprintf('Artwork request %s - %s', $request->request_number, $outcome),
            sprintf("Your request %s has been %s.\n\n%s\n\n%s\n",
                $request->request_number, $outcome, implode("\n", $lines), $request->review_notes ?: '')
        );
    }

    /**
     * Send through whatever the site already uses.
     *
     * ahgCorePlugin owns the SMTP settings and the sending itself, so this
     * defers to EmailService rather than inventing a second mail path that
     * would then need its own configuration screen. mail() is the fallback for
     * an install where SMTP was never set up: worth attempting, since a request
     * nobody is told about is the one failure this plugin cannot tolerate.
     */
    protected static function sendEmail(string $to, string $subject, string $body): void
    {
        if (!$to) {
            return;
        }

        try {
            if (class_exists('\AhgCore\Services\EmailService')
                && \AhgCore\Services\EmailService::isEnabled()) {
                \AhgCore\Services\EmailService::send($to, $subject, $body);

                return;
            }

            mail($to, $subject, $body);
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Notification failure must not roll back the request itself.
        }
    }

    /**
     * One attempt at writing the request, its works and its log entry, in a
     * single transaction so a refused number leaves nothing behind.
     */
    protected static function insertRequest(array $data, array $objectIds, bool $submit): int
    {
        return DB::connection()->transaction(static function () use ($data, $objectIds, $submit) {
            $requestId = DB::table('artwork_request')->insertGetId([
                'request_number' => self::nextRequestNumber(),
                'requester_user_id' => $data['requester_user_id'] ?? null,
                'requester_name' => $data['requester_name'] ?? null,
                'requester_email' => $data['requester_email'] ?? null,
                'department' => $data['department'] ?? null,
                'status' => $submit ? 'submitted' : 'draft',
                'purpose' => $data['purpose'] ?? null,
                'justification' => $data['justification'] ?? null,
                'requested_from' => $data['requested_from'] ?? null,
                'requested_to' => $data['requested_to'] ?? null,
                'placement_building' => $data['placement_building'] ?? null,
                'placement_floor' => $data['placement_floor'] ?? null,
                'placement_room' => $data['placement_room'] ?? null,
                'placement_occupant' => $data['placement_occupant'] ?? null,
                'placement_notes' => $data['placement_notes'] ?? null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            foreach ($objectIds as $objectId) {
                $conflicts = ($data['requested_from'] ?? null) && ($data['requested_to'] ?? null)
                    ? self::findConflicts($objectId, $data['requested_from'], $data['requested_to'], $requestId)
                    : [];

                DB::table('artwork_request_object')->insert([
                    'request_id' => $requestId,
                    'information_object_id' => $objectId,
                    'object_title' => self::objectTitle($objectId),
                    'object_identifier' => self::objectIdentifier($objectId),
                    'status' => 'requested',
                    'conflict_note' => $conflicts
                        ? implode('; ', array_column($conflicts, 'detail'))
                        : null,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }

            self::log($requestId, $submit ? 'submitted' : 'created', $data['requester_name'] ?? null, null, $data['requester_user_id'] ?? null);

            return $requestId;
        });
    }

    protected static function nextRequestNumber(): string
    {
        // Highest number used this year, not a count: a count reuses a number
        // as soon as an older request is removed, and the save then fails.
        $year = date('Y');
        $prefix = "AR-{$year}-";
        $highest = (int) DB::table('artwork_request')
            ->where('request_number', 'like', $prefix.'%')
            ->selectRaw('MAX(CAST(SUBSTRING(request_number, ?) AS UNSIGNED)) AS n', [strlen($prefix) + 1])
            ->value('n');

        return sprintf('%s%04d', $prefix, $highest + 1);
    }

    protected static function objectTitle(int $objectId): ?string
    {
        return DB::table('information_object_i18n')
            ->where('id', $objectId)
            ->orderByRaw("culture = 'en' DESC")
            ->value('title');
    }

    protected static function objectIdentifier(int $objectId): ?string
    {
        return DB::table('information_object')->where('id', $objectId)->value('identifier');
    }

    protected static function hasTable(string $table): bool
    {
        try {
            return DB::schema()->hasTable($table);
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return false;
        }
    }

    // ------------------------------------------------------ approver settings

    /**
     * Everyone who reviews requests, with the user behind each row.
     *
     * Inactive rows are returned too. Turning an approver off is not the same as
     * never having had one, and a settings screen that hides what it disabled
     * invites the same person being added twice.
     */
    public static function approvers(): array
    {
        return DB::table('artwork_request_approver as ara')
            ->join('user as u', 'ara.user_id', '=', 'u.id')
            ->select('ara.id', 'ara.user_id', 'ara.department', 'ara.email_notifications',
                     'ara.active', 'ara.created_at', 'u.username', 'u.email')
            ->orderByDesc('ara.active')
            ->orderBy('u.username')
            ->get()
            ->all();
    }

    /**
     * Add an approver, identified by username or email.
     *
     * Returns null when no such user exists, so the screen can say which of the
     * two things went wrong rather than reporting a generic failure.
     */
    public static function addApprover(string $userRef, ?string $department, bool $emailNotifications = true): ?int
    {
        $userRef = trim($userRef);

        if ('' === $userRef) {
            return null;
        }

        $user = DB::table('user')
            ->where('username', $userRef)
            ->orWhere('email', $userRef)
            ->select('id')
            ->first();

        if (!$user) {
            return null;
        }

        $department = ('' === trim((string) $department)) ? null : trim((string) $department);

        // The unique key is (user_id, department), and NULL never equals NULL in
        // MySQL - so the general queue would happily take the same person twice
        // if this relied on the constraint alone.
        $existing = DB::table('artwork_request_approver')
            ->where('user_id', $user->id)
            ->when(null === $department,
                static fn ($q) => $q->whereNull('department'),
                static fn ($q) => $q->where('department', $department))
            ->first();

        if ($existing) {
            DB::table('artwork_request_approver')
                ->where('id', $existing->id)
                ->update(['active' => 1, 'email_notifications' => $emailNotifications ? 1 : 0]);

            return (int) $existing->id;
        }

        return (int) DB::table('artwork_request_approver')->insertGetId([
            'user_id' => (int) $user->id,
            'department' => $department,
            'email_notifications' => $emailNotifications ? 1 : 0,
            'active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function setApproverActive(int $approverId, bool $active): void
    {
        DB::table('artwork_request_approver')
            ->where('id', $approverId)
            ->update(['active' => $active ? 1 : 0]);
    }

    public static function setApproverNotifications(int $approverId, bool $on): void
    {
        DB::table('artwork_request_approver')
            ->where('id', $approverId)
            ->update(['email_notifications' => $on ? 1 : 0]);
    }

    public static function removeApprover(int $approverId): void
    {
        DB::table('artwork_request_approver')->where('id', $approverId)->delete();
    }

    /**
     * Users who could be made approvers, for the picker.
     */
    public static function candidateUsers(int $limit = 500): array
    {
        return DB::table('user')
            ->whereNotNull('username')
            ->select('id', 'username', 'email')
            ->orderBy('username')
            ->limit($limit)
            ->get()
            ->all();
    }

    // --------------------------------------------------- due-soon reminders

    /**
     * Placements coming up for return within $withinDays.
     *
     * Deliberately a different log event from `reminded`. If both used the same
     * one, a courtesy nudge sent on the Monday would suppress the overdue chase
     * on the Friday, and the reminder that actually matters would be the one
     * silently skipped.
     */
    public static function dueSoonNeedingReminder(int $withinDays = 7, int $everyDays = 7): array
    {
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$everyDays} days"));
        $horizon = date('Y-m-d', strtotime("+{$withinDays} days"));

        return DB::table('artwork_request as ar')
            ->join('artwork_request_object as aro', 'aro.request_id', '=', 'ar.id')
            ->whereIn('ar.status', ['approved', 'fulfilled'])
            ->whereIn('aro.status', ['approved', 'issued'])
            ->whereDate('ar.requested_to', '>=', date('Y-m-d'))
            ->whereDate('ar.requested_to', '<=', $horizon)
            ->whereNotExists(function ($q) use ($cutoff) {
                $q->select(DB::raw(1))
                    ->from('artwork_request_log')
                    ->whereColumn('artwork_request_log.request_id', 'ar.id')
                    ->where('artwork_request_log.event', 'reminded_due_soon')
                    ->where('artwork_request_log.created_at', '>=', $cutoff);
            })
            ->select('ar.id', 'ar.request_number', 'ar.requester_name', 'ar.requester_email',
                     'ar.department', 'ar.requested_to', 'ar.placement_building',
                     'ar.placement_room', 'ar.placement_occupant')
            ->distinct()
            ->orderBy('ar.requested_to')
            ->get()
            ->all();
    }

    public static function sendDueSoonReminders(int $withinDays = 7, int $everyDays = 7): int
    {
        $sent = 0;

        foreach (self::dueSoonNeedingReminder($withinDays, $everyDays) as $r) {
            $days = (int) ceil((strtotime((string) $r->requested_to) - time()) / 86400);
            $where = trim(($r->placement_building ?? '').' '.($r->placement_room ?? ''));

            $body = sprintf(
                "%s is due back on %s, in %d day(s).\n\nRequest: %s\nPlacement: %s\nWith: %s\n\n".
                "No action is needed if it is coming back as arranged. If you would like to keep it ".
                "longer, ask the gallery to extend the placement before the date above.\n",
                $r->request_number,
                $r->requested_to,
                max(0, $days),
                $r->request_number,
                $where ?: 'not recorded',
                $r->placement_occupant ?: $r->requester_name
            );

            if ($r->requester_email) {
                self::sendEmail($r->requester_email, 'Artwork due back soon: '.$r->request_number, $body);
            }

            foreach (self::approversFor($r->department) as $approver) {
                self::sendEmail($approver->email, 'Artwork due back soon: '.$r->request_number, $body);
            }

            self::log((int) $r->id, 'reminded_due_soon', null, "Due in {$days} day(s); courtesy reminder sent");
            ++$sent;
        }

        return $sent;
    }

    /**
     * Resolve works for the request form, before any request exists.
     *
     * The form needs titles for works the user has chosen but not yet submitted -
     * on a first pick, and again when a validation error sends the form back.
     * Unknown ids are returned too, flagged, rather than silently dropped: a work
     * that vanishes from the list without explanation reads as the form eating
     * input.
     *
     * @param int[] $ids
     *
     * @return array<int, object> {id, title, identifier, exists}
     */
    public static function worksByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if (!$ids) {
            return [];
        }

        $rows = DB::table('information_object')
            ->whereIn('id', $ids)
            ->pluck('identifier', 'id')
            ->all();

        $out = [];

        foreach ($ids as $id) {
            $known = array_key_exists($id, $rows);

            $out[] = (object) [
                'id' => $id,
                'title' => $known ? self::objectTitle($id) : null,
                'identifier' => $known ? ($rows[$id] ?: null) : null,
                'exists' => $known,
            ];
        }

        return $out;
    }

    /**
     * Object ids from a submitted form, however they were entered.
     *
     * The picker builds `object_ids[]` with script. The plain-text field beside
     * it is what makes the form completable when that script has not run - so
     * both are read here rather than the form having a hidden dependency on
     * JavaScript to be submittable at all.
     *
     * Each entry is a record id, an identifier (e.g. FINAL5-001) or a gallery
     * object number; see resolveWorkRef(). Entries that match no record, or
     * more than one, are left out and explained in $errors. The typed field used
     * to be split on every non-digit, so "FINAL5-001" became ids 5 and 1.
     */
    public static function objectIdsFromRequest(array $listed, ?string $typed, ?array &$errors = null): array
    {
        $errors = [];
        $refs = array_map('strval', $listed);

        foreach (preg_split('/[,;\r\n]+/', (string) $typed) ?: [] as $part) {
            $part = trim($part);
            // "128 254" was accepted before: keep reading space-separated ids.
            if (preg_match('/^\d+(\s+\d+)+$/', $part)) {
                array_push($refs, ...preg_split('/\s+/', $part));
            } else {
                $refs[] = $part;
            }
        }

        $ids = [];

        foreach ($refs as $ref) {
            $ref = trim($ref);
            if ('' === $ref) {
                continue;
            }
            $found = self::resolveWorkRef($ref);
            if (isset($found['id'])) {
                $ids[] = $found['id'];
            } else {
                $errors[] = $found['error'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The record a requester means by what they typed.
     *
     * Any existing description may be requested, as by record id before: a
     * number is a record id when such a record exists, otherwise everything is
     * looked up as an identifier, then as the object number a gallery record
     * keeps in its galleryData. Returns ['id' => int] or ['error' => string].
     */
    public static function resolveWorkRef(string $ref): array
    {
        $ref = trim($ref);
        if ('' === $ref || mb_strlen($ref) > 255) {
            return ['error' => 'Give an identifier or a record id.'];
        }

        if (ctype_digit($ref) && (int) $ref > 1
            && DB::table('information_object')->where('id', (int) $ref)->exists()) {
            return ['id' => (int) $ref];
        }

        $ids = DB::table('information_object')
            ->where('identifier', $ref)
            ->where('id', '>', 1)
            ->limit(3)
            ->pluck('id')
            ->all();

        if (!$ids) {
            // Gallery object number, held in the galleryData property as JSON.
            $needle = substr(json_encode($ref, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);
            $candidates = DB::table('property as p')
                ->join('property_i18n as pi', 'pi.id', '=', 'p.id')
                ->where('p.name', 'galleryData')
                ->where('pi.value', 'like', '%'.addcslashes($needle, '%_\\').'%')
                ->select('p.object_id', 'pi.value')
                ->limit(50)
                ->get();
            foreach ($candidates as $c) {
                $data = json_decode((string) $c->value, true);
                if (is_array($data) && isset($data['object_number'])
                    && 0 === strcasecmp(trim((string) $data['object_number']), $ref)) {
                    $ids[] = (int) $c->object_id;
                }
            }
            $ids = array_values(array_unique($ids));
        }

        if (1 === count($ids)) {
            return ['id' => (int) $ids[0]];
        }

        if ($ids) {
            return ['error' => sprintf('"%s" matches more than one record - add it by record id instead.', $ref)];
        }

        return ['error' => sprintf('No record has the identifier or record id "%s".', $ref)];
    }
}
