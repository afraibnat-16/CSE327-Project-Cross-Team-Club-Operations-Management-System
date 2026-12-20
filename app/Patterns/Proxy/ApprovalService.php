<?php

namespace App\Patterns\Proxy;

use App\Enums\Office;
use App\Enums\Team;
use App\Models\Notice;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Adapter\EloquentSponsorAdapter;
use App\Patterns\Factory\ApprovalFactory;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use App\Services\StageAdvancer;
use Closure;
use DomainException;
use InvalidArgumentException;

/**
 * The real service for Admin work. The proxy checks teams; this class checks
 * business rules and saves each change.
 */
final class ApprovalService implements ApprovalServiceInterface
{
    /** @param Closure $tell Saves a notice for a team about a sponsor. */
    public function __construct(
        private StageAdvancer $advancer,
        private ActivityLogger $logger,
        private Closure $tell,
    ) {}

    /** Claim a finalized sponsor for the acting Admin member. */
    public function claimSponsor(int $sponsorId, Actor $actor): void
    {
        $sponsor = Sponsor::findOrFail($sponsorId);

        if ($sponsor->deal_status !== 'finalized') {
            throw new DomainException('Only a finalized sponsor can be claimed.');
        }
        if ($sponsor->adminOwnerAssignment() !== null) {
            throw new DomainException('This sponsor already has an Admin owner.');
        }

        $sponsor->assignments()->create([
            'user_id' => $actor->id,
            'team' => 'admin',
            'duty' => 'owner',
            'how' => 'self',
            'claimed_at' => now(),
        ]);

        $this->logger->log($sponsorId, $actor->id, 'sponsor_claimed', $sponsor->organization_name);
    }

    /** Assign a finalized sponsor to an Admin member and notify the Admin team. */
    public function assignSponsor(int $sponsorId, int $adminUserId, Actor $actor): void
    {
        $sponsor = Sponsor::findOrFail($sponsorId);
        $member = User::findOrFail($adminUserId);

        if ($sponsor->deal_status !== 'finalized') {
            throw new DomainException('Only a finalized sponsor can be assigned.');
        }
        if ($member->team !== Team::Admin) {
            throw new DomainException('Please choose a member of the Admin team.');
        }
        if (! $member->active) {
            throw new DomainException($member->name.' is switched off.');
        }

        // The Coordinator may move a sponsor from one Admin member to another.
        $sponsor->assignments()->where('team', 'admin')->where('duty', 'owner')->delete();
        $sponsor->assignments()->create([
            'user_id' => $member->id,
            'team' => 'admin',
            'duty' => 'owner',
            'how' => 'assigned',
            'assigned_by' => $actor->id,
            'claimed_at' => now(),
        ]);

        ($this->tell)('admin', $sponsorId, $sponsor->organization_name.' was assigned to '.$member->name.'.');
        $this->logger->log($sponsorId, $actor->id, 'sponsor_assigned', $member->name);
    }

    /** Record an office application after its prerequisite checks pass. */
    public function submitApproval(int $sponsorId, Office $office, ?string $reference, Actor $actor): void
    {
        if ($office === Office::GatePass) {
            throw new DomainException('Gate passes are logged one event day at a time.');
        }

        $sponsor = $this->loadOwned($sponsorId, $actor);
        $approval = $this->approvalFor($sponsor, $office);

        if (! in_array($approval->status, ['pending', 'rejected'], true)) {
            throw new DomainException('This application is already '.$approval->status.'.');
        }

        // Factory Method: the office's approval object decides if it can be submitted.
        $request = ApprovalFactory::make($office);

        if (! $request->canSubmit(new EloquentSponsorAdapter($sponsor))) {
            throw new DomainException($request->label().' cannot be submitted yet. Finish the step before it first.');
        }

        $approval->update([
            'status' => 'submitted',
            'submitted_on' => now()->toDateString(),
            'reference' => $reference,
            'remarks' => null,
            'decided_on' => null,
        ]);

        $this->logger->log($sponsorId, $actor->id, 'approval_submitted', $request->label());
    }

    /** Record the office's approval or rejection, then advance the stage if possible. */
    public function decideApproval(int $sponsorId, Office $office, bool $approved, ?string $remarks, Actor $actor): void
    {
        if ($office === Office::GatePass) {
            throw new DomainException('Gate passes are logged one event day at a time.');
        }

        $sponsor = $this->loadOwned($sponsorId, $actor);
        $approval = $this->approvalFor($sponsor, $office);

        if ($approval->status !== 'submitted') {
            throw new DomainException('Submit the application before recording the reply.');
        }

        $label = ApprovalFactory::make($office)->label();
        $approval->update([
            'status' => $approved ? 'approved' : 'rejected',
            'decided_on' => now()->toDateString(),
            'remarks' => $remarks,
        ]);

        $this->logger->log($sponsorId, $actor->id, $approved ? 'approval_approved' : 'approval_rejected', $label);

        if (! $approved) {
            $message = $sponsor->organization_name.': '.$label.' rejected the application.'
                .($remarks ? ' Reason: '.$remarks : '');
            ($this->tell)('corporate', $sponsorId, $message);
            ($this->tell)('coordinator', $sponsorId, $message);

            return;
        }

        if ($office === Office::OpsManagement) {
            ($this->tell)('provision', $sponsorId, $sponsor->organization_name.': O&M approved, electricity and special items can go ahead.');
        }

        $this->advancer->refresh($sponsor, $actor);
    }

    /** Mark one event day's entry or exit pass as issued. */
    public function markGatePass(int $sponsorId, int $eventDayId, string $kind, Actor $actor): void
    {
        if (! in_array($kind, ['entry', 'exit'], true)) {
            throw new InvalidArgumentException("A gate pass is either 'entry' or 'exit'.");
        }

        $sponsor = $this->loadOwned($sponsorId, $actor);

        // Factory Method again: gate passes stay locked until O&M approves.
        $request = ApprovalFactory::make(Office::GatePass);

        if (! $request->canSubmit(new EloquentSponsorAdapter($sponsor))) {
            throw new DomainException('Gate passes unlock after Operations & Management approves.');
        }

        $day = $sponsor->eventDays->firstWhere('id', $eventDayId);

        if ($day === null) {
            throw new DomainException('That event day does not belong to this sponsor.');
        }

        // The database stores pass state as a boolean: true means issued.
        $day->update([$kind.'_pass' => true]);
        $this->logger->log($sponsorId, $actor->id, 'gate_pass_issued', $kind.' pass for '.$day->event_date->format('Y-m-d'));

        // Approve the gate-pass record only after every day's two booleans are true.
        $sponsor->load('eventDays');
        $allIssued = $sponsor->eventDays->isNotEmpty()
            && $sponsor->eventDays->every(fn ($eventDay) => $eventDay->entry_pass === true && $eventDay->exit_pass === true);

        if ($allIssued) {
            $approval = $this->approvalFor($sponsor, Office::GatePass);
            $approval->update([
                'status' => 'approved',
                'submitted_on' => $approval->submitted_on ?? now()->toDateString(),
                'decided_on' => now()->toDateString(),
            ]);
            $this->advancer->refresh($sponsor, $actor);
        }
    }

    /** Mark an unread Admin notice as read through the service layer. */
    public function markNoticeAsRead(int $noticeId, Actor $actor): void
    {
        Notice::query()
            ->whereKey($noticeId)
            ->where('team', Team::Admin->value)
            ->whereNull('read_at')
            ->firstOrFail()
            ->update(['read_at' => now()]);
    }

    /** Load the sponsor and ensure an Admin member owns it. */
    private function loadOwned(int $sponsorId, Actor $actor): Sponsor
    {
        $sponsor = Sponsor::with(['approvals', 'representatives', 'eventDays'])->findOrFail($sponsorId);

        if ($actor->team === Team::Coordinator) {
            return $sponsor;
        }

        $owner = $sponsor->adminOwnerAssignment();

        if ($owner === null || (int) $owner->user_id !== $actor->id) {
            throw new DomainException('Claim this sponsor first. Only its Admin owner can do this.');
        }

        return $sponsor;
    }

    /** Find the approval row for the requested office. */
    private function approvalFor(Sponsor $sponsor, Office $office)
    {
        $approval = $sponsor->approvals->firstWhere('office', $office->value);

        if ($approval === null) {
            throw new DomainException('This sponsor has no '.$office->label().' record.');
        }

        return $approval;
    }
}
