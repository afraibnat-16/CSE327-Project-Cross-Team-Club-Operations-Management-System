<?php

namespace Tests\Unit\Patterns;

use App\Enums\Office;
use App\Enums\Team;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Proxy\AccessGuard;
use App\Patterns\Proxy\ApprovalServiceInterface;
use App\Patterns\Proxy\ApprovalServiceProxy;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use PHPUnit\Framework\TestCase;

/** A stand-in Admin service that records which calls reach it. */
class FakeApprovalService implements ApprovalServiceInterface
{
    public array $calls = [];

    public function claimSponsor(int $sponsorId, Actor $actor): void
    {
        $this->calls[] = 'claimSponsor';
    }

    public function assignSponsor(int $sponsorId, int $adminUserId, Actor $actor): void
    {
        $this->calls[] = 'assignSponsor';
    }

    public function submitApproval(int $sponsorId, Office $office, ?string $reference, Actor $actor): void
    {
        $this->calls[] = 'submitApproval';
    }

    public function decideApproval(int $sponsorId, Office $office, bool $approved, ?string $remarks, Actor $actor): void
    {
        $this->calls[] = 'decideApproval';
    }

    public function markGatePass(int $sponsorId, int $eventDayId, string $kind, Actor $actor): void
    {
        $this->calls[] = 'markGatePass';
    }

    public function markNoticeAsRead(int $noticeId, Actor $actor): void
    {
        $this->calls[] = 'markNoticeAsRead';
    }
}

/** Checks that the approval proxy allows only the configured teams. */
class PatternsDay4Test extends TestCase
{
    private FakeApprovalService $fake;

    private ApprovalServiceProxy $proxy;

    protected function setUp(): void
    {
        $logger = ActivityLogger::getInstance();
        $logger->clear();
        $logger->setWriter(null);
        $this->fake = new FakeApprovalService;
        $this->proxy = new ApprovalServiceProxy($this->fake, new AccessGuard($logger));
    }

    private function actor(Team $team): Actor
    {
        return new Actor(1, 'Someone', $team);
    }

    public function test_admin_may_claim_a_sponsor(): void
    {
        $this->proxy->claimSponsor(7, $this->actor(Team::Admin));
        $this->assertSame(['claimSponsor'], $this->fake->calls);
    }

    public function test_corporate_may_not_claim_a_sponsor(): void
    {
        $this->expectException(AccessDenied::class);
        $this->proxy->claimSponsor(7, $this->actor(Team::Corporate));
    }

    public function test_only_the_coordinator_may_assign_a_sponsor(): void
    {
        $this->proxy->assignSponsor(7, 3, $this->actor(Team::Coordinator));
        $this->assertSame(['assignSponsor'], $this->fake->calls);
        $this->expectException(AccessDenied::class);
        $this->proxy->assignSponsor(7, 3, $this->actor(Team::Admin));
    }

    public function test_the_coordinator_may_not_self_claim(): void
    {
        $this->expectException(AccessDenied::class);
        $this->proxy->claimSponsor(7, $this->actor(Team::Coordinator));
    }

    public function test_provision_may_not_record_an_approval(): void
    {
        $this->expectException(AccessDenied::class);
        $this->proxy->decideApproval(7, Office::StudentAffairs, true, null, $this->actor(Team::Provision));
    }

    public function test_admin_may_submit_decide_and_mark_gate_passes(): void
    {
        $admin = $this->actor(Team::Admin);
        $this->proxy->submitApproval(7, Office::StudentAffairs, 'SA-1', $admin);
        $this->proxy->decideApproval(7, Office::StudentAffairs, true, null, $admin);
        $this->proxy->markGatePass(7, 1, 'entry', $admin);
        $this->assertSame(['submitApproval', 'decideApproval', 'markGatePass'], $this->fake->calls);
    }

    public function test_a_blocked_attempt_is_written_to_the_log(): void
    {
        try {
            $this->proxy->markGatePass(7, 1, 'entry', $this->actor(Team::Corporate));
        } catch (AccessDenied) {
        }
        $this->assertSame('access_denied', ActivityLogger::getInstance()->entries()[0]['action']);
    }
}
