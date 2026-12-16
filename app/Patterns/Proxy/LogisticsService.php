<?php

namespace App\Patterns\Proxy;

use App\Enums\BoothLocation;
use App\Enums\Stage;
use App\Enums\Team;
use App\Models\EventDay;
use App\Models\Notice;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use App\Services\StageAdvancer;
use DomainException;

/**
 * The real service for the Provision team's work. It has no team checks (the
 * proxy does that) but it does check the business rules.
 */
final class LogisticsService implements LogisticsServiceInterface
{
    public function __construct(
        private StageAdvancer $advancer,
        private ActivityLogger $logger,
    ) {}

    /** Save the spot for one event day, then recheck setup. */
    public function setLocation(int $eventDayId, BoothLocation $location, Actor $actor): void
    {
        $day = EventDay::with('sponsor')->findOrFail($eventDayId);
        $this->assertPlannable($day->sponsor);

        $day->update(['location' => $location->value]);
        $this->logger->log($day->sponsor_id, $actor->id, 'location_set', $day->event_date->format('Y-m-d').' at '.$location->label());

        $this->syncSetup($day->sponsor, $actor);
    }

    /** Mark a day as set up (needs a spot and at least one crew member), then recheck setup. */
    public function setSetupDone(int $eventDayId, bool $done, Actor $actor): void
    {
        $day = EventDay::with('sponsor')->findOrFail($eventDayId);
        $sponsor = $day->sponsor;
        $this->assertPlannable($sponsor);

        if ($done) {
            if ($day->location === null) {
                throw new DomainException('Choose a spot for this day first.');
            }
            if (! $sponsor->crew()->exists()) {
                throw new DomainException('Add at least one setup crew member first.');
            }
        }

        $day->update(['setup_done' => $done]);
        $this->logger->log($sponsor->id, $actor->id, $done ? 'setup_done' : 'setup_undone', $day->event_date->format('Y-m-d'));

        $this->syncSetup($sponsor, $actor);
    }

    /** Put a Provision member on the sponsor's setup crew. */
    public function addCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $sponsor = Sponsor::findOrFail($sponsorId);
        $member = User::findOrFail($userId);
        $this->assertPlannable($sponsor);

        if ($member->team !== Team::Provision) {
            throw new DomainException('Please choose a member of the Provision team.');
        }
        if (! $member->active) {
            throw new DomainException($member->name.' is switched off.');
        }
        if ($sponsor->crew()->where('user_id', $member->id)->exists()) {
            throw new DomainException($member->name.' is already on this crew.');
        }

        // "self" means the member added themselves; "assigned" means someone else added them.
        $assignedByOther = $member->id !== $actor->id;

        $sponsor->assignments()->create([
            'user_id' => $member->id,
            'team' => 'provision',
            'duty' => 'crew',
            'how' => $assignedByOther ? 'assigned' : 'self',
            'assigned_by' => $assignedByOther ? $actor->id : null,
            'claimed_at' => now(),
        ]);

        $this->logger->log($sponsorId, $actor->id, 'crew_added', $member->name);
    }

    /** Take a member off the sponsor's setup crew. */
    public function removeCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $sponsor = Sponsor::findOrFail($sponsorId);
        $this->assertPlannable($sponsor);

        // A day marked "set up" needs a crew, so the last member cannot leave while one exists.
        $isLastMember = $sponsor->crew()->count() === 1 && $sponsor->crew()->where('user_id', $userId)->exists();
        if ($isLastMember && $sponsor->eventDays()->where('setup_done', true)->exists()) {
            throw new DomainException('Mark the days as not set up before removing the last crew member.');
        }

        $sponsor->crew()->where('user_id', $userId)->delete();
        $this->logger->log($sponsorId, $actor->id, 'crew_removed', 'member '.$userId);
    }

    /** Record the booth arriving on one day; this can move the sponsor to On campus. */
    public function markEntered(int $eventDayId, Actor $actor): void
    {
        $day = EventDay::with('sponsor')->findOrFail($eventDayId);
        $sponsor = $day->sponsor;

        if (! in_array($sponsor->stage, [Stage::Ready, Stage::OnCampus], true)) {
            throw new DomainException($sponsor->organization_name.' is not ready to arrive yet. Its stage is '.$sponsor->stage->label().'.');
        }
        // The database keeps pass state as a boolean: true means issued.
        if (! $day->entry_pass) {
            throw new DomainException('The entry pass for this day has not been issued.');
        }
        if ($day->arrived_at !== null) {
            throw new DomainException('This booth is already marked as entered for this day.');
        }

        $day->update(['arrived_at' => now()]);
        $this->logger->log($sponsor->id, $actor->id, 'entered', $day->event_date->format('Y-m-d'));

        $this->advancer->refresh($sponsor, $actor);
    }

    /** Record the booth leaving on one day; this can move the sponsor to Completed. */
    public function markExited(int $eventDayId, Actor $actor): void
    {
        $day = EventDay::with('sponsor')->findOrFail($eventDayId);
        $sponsor = $day->sponsor;

        if ($day->arrived_at === null) {
            throw new DomainException('Mark this booth as entered before marking it as exited.');
        }
        if (! $day->exit_pass) {
            throw new DomainException('The exit pass for this day has not been issued.');
        }
        if ($day->left_at !== null) {
            throw new DomainException('This booth is already marked as exited for this day.');
        }

        $day->update(['left_at' => now()]);
        $this->logger->log($sponsor->id, $actor->id, 'exited', $day->event_date->format('Y-m-d'));

        $this->advancer->refresh($sponsor, $actor);
    }

    /** Mark one unread Provision notice as read (a missing or already-read one is an error). */
    public function markNoticeAsRead(int $noticeId, Actor $actor): void
    {
        Notice::query()
            ->whereKey($noticeId)
            ->where('team', Team::Provision->value)
            ->whereNull('read_at')
            ->firstOrFail()
            ->update(['read_at' => now()]);
    }

    // Setup can be planned from Logistics until the booth arrives.
    private function assertPlannable(Sponsor $sponsor): void
    {
        if (! in_array($sponsor->stage, [Stage::Logistics, Stage::Ready], true)) {
            throw new DomainException('Setup can only be planned after Student Affairs approves and before the booth arrives.');
        }
    }

    // setup_arranged follows the event days: true only when every day has a spot and is set up.
    private function syncSetup(Sponsor $sponsor, Actor $actor): void
    {
        $sponsor->refreshSetupArranged();

        // Ask the stage mover whether the sponsor can now go on to the next stage.
        $this->advancer->refresh($sponsor, $actor);
    }
}
