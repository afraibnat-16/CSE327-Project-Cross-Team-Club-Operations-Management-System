<?php

namespace App\Patterns\Proxy;

use App\Enums\BoothLocation;
use App\Patterns\Support\Actor;

/** What the Provision screens can ask for. The real service and its proxy both offer exactly these. */
interface LogisticsServiceInterface
{
    /** Choose the spot for one event day. */
    public function setLocation(int $eventDayId, BoothLocation $location, Actor $actor): void;

    /** Mark one event day as set up (or not). */
    public function setSetupDone(int $eventDayId, bool $done, Actor $actor): void;

    /** Add a Provision member to a sponsor's setup crew. */
    public function addCrewMember(int $sponsorId, int $userId, Actor $actor): void;

    /** Take a member off a sponsor's setup crew. */
    public function removeCrewMember(int $sponsorId, int $userId, Actor $actor): void;

    /** Record that the booth came in through the gate on this event day. */
    public function markEntered(int $eventDayId, Actor $actor): void;

    /** Record that the booth left on this event day. */
    public function markExited(int $eventDayId, Actor $actor): void;

    /** Mark one unread Provision notice as read. */
    public function markNoticeAsRead(int $noticeId, Actor $actor): void;
}
