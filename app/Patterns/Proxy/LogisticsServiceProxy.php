<?php

namespace App\Patterns\Proxy;

use App\Enums\BoothLocation;
use App\Enums\Team;
use App\Models\EventDay;
use App\Patterns\Support\Actor;
use Closure;

/**
 * Proxy for the Provision service: checks the member's team, then passes the call on.
 */
final class LogisticsServiceProxy implements LogisticsServiceInterface
{
    // Provision does the work; the Coordinator may step in for any of it.
    private const ALLOWED = [Team::Provision, Team::Coordinator];

    public function __construct(
        private LogisticsServiceInterface $real,
        private AccessGuard $guard,
        // Optional: lets a test say which sponsor a day belongs to without a database.
        private ?Closure $sponsorLookup = null,
    ) {}

    /** Check the team, then choose the spot for a day. */
    public function setLocation(int $eventDayId, BoothLocation $location, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'setLocation', $actor, $this->sponsorOf($eventDayId));
        $this->real->setLocation($eventDayId, $location, $actor);
    }

    /** Check the team, then mark a day as set up. */
    public function setSetupDone(int $eventDayId, bool $done, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'setSetupDone', $actor, $this->sponsorOf($eventDayId));
        $this->real->setSetupDone($eventDayId, $done, $actor);
    }

    /** Check the team, then add a crew member. */
    public function addCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'addCrewMember', $actor, $sponsorId);
        $this->real->addCrewMember($sponsorId, $userId, $actor);
    }

    /** Check the team, then remove a crew member. */
    public function removeCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'removeCrewMember', $actor, $sponsorId);
        $this->real->removeCrewMember($sponsorId, $userId, $actor);
    }

    /** Check the team, then record the booth's arrival. */
    public function markEntered(int $eventDayId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'markEntered', $actor, $this->sponsorOf($eventDayId));
        $this->real->markEntered($eventDayId, $actor);
    }

    /** Check the team, then record the booth's departure. */
    public function markExited(int $eventDayId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'markExited', $actor, $this->sponsorOf($eventDayId));
        $this->real->markExited($eventDayId, $actor);
    }

    /** Check the team, then mark a notice as read. */
    public function markNoticeAsRead(int $noticeId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'markNoticeAsRead', $actor);
        $this->real->markNoticeAsRead($noticeId, $actor);
    }

    // The log entry should name the sponsor, so look it up from the event day.
    private function sponsorOf(int $eventDayId): ?int
    {
        if ($this->sponsorLookup !== null) {
            return ($this->sponsorLookup)($eventDayId);
        }

        return EventDay::find($eventDayId)?->sponsor_id;
    }
}
