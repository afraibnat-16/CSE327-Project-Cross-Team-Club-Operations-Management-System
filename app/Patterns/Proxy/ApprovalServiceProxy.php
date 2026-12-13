<?php

namespace App\Patterns\Proxy;

use App\Enums\Office;
use App\Enums\Team;
use App\Patterns\Support\Actor;

/** Checks team access before passing Admin service actions to the real service. */
final class ApprovalServiceProxy implements ApprovalServiceInterface
{
    // Which teams may do each action.
    private const RULES = [
        'claimSponsor' => [Team::Admin],
        'assignSponsor' => [Team::Coordinator],
        'submitApproval' => [Team::Admin, Team::Coordinator],
        'decideApproval' => [Team::Admin, Team::Coordinator],
        'markGatePass' => [Team::Admin, Team::Coordinator],
        'markNoticeAsRead' => [Team::Admin, Team::Coordinator],
    ];

    public function __construct(
        private ApprovalServiceInterface $real,
        private AccessGuard $guard,
    ) {}

    /** Only an Admin member may claim a sponsor. */
    public function claimSponsor(int $sponsorId, Actor $actor): void
    {
        $this->guard->check(self::RULES['claimSponsor'], 'claimSponsor', $actor, $sponsorId);
        $this->real->claimSponsor($sponsorId, $actor);
    }

    /** Only the Coordinator may assign a sponsor to an Admin member. */
    public function assignSponsor(int $sponsorId, int $adminUserId, Actor $actor): void
    {
        $this->guard->check(self::RULES['assignSponsor'], 'assignSponsor', $actor, $sponsorId);
        $this->real->assignSponsor($sponsorId, $adminUserId, $actor);
    }

    /** Admin and Coordinator members may record an application submission. */
    public function submitApproval(int $sponsorId, Office $office, ?string $reference, Actor $actor): void
    {
        $this->guard->check(self::RULES['submitApproval'], 'submitApproval', $actor, $sponsorId);
        $this->real->submitApproval($sponsorId, $office, $reference, $actor);
    }

    /** Admin and Coordinator members may record an office decision. */
    public function decideApproval(int $sponsorId, Office $office, bool $approved, ?string $remarks, Actor $actor): void
    {
        $this->guard->check(self::RULES['decideApproval'], 'decideApproval', $actor, $sponsorId);
        $this->real->decideApproval($sponsorId, $office, $approved, $remarks, $actor);
    }

    /** Admin and Coordinator members may issue a gate pass. */
    public function markGatePass(int $sponsorId, int $eventDayId, string $kind, Actor $actor): void
    {
        $this->guard->check(self::RULES['markGatePass'], 'markGatePass', $actor, $sponsorId);
        $this->real->markGatePass($sponsorId, $eventDayId, $kind, $actor);
    }

    /** Check access before marking a notice as read. */
    public function markNoticeAsRead(int $noticeId, Actor $actor): void
    {
        $this->guard->check(self::RULES['markNoticeAsRead'], 'markNoticeAsRead', $actor);
        $this->real->markNoticeAsRead($noticeId, $actor);
    }
}
