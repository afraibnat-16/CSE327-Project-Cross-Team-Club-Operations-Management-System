<?php

namespace Tests\Unit\Patterns;

use App\Enums\BoothLocation;
use App\Enums\Team;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Proxy\AccessGuard;
use App\Patterns\Proxy\LogisticsServiceInterface;
use App\Patterns\Proxy\LogisticsServiceProxy;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use PHPUnit\Framework\TestCase;

/** A stand-in for the real Provision service that remembers which actions were called. */
class FakeLogisticsService implements LogisticsServiceInterface
{
    public array $calls = [];

    public function setLocation(int $eventDayId, BoothLocation $location, Actor $actor): void
    {
        $this->calls[] = 'setLocation';
    }

    public function setSetupDone(int $eventDayId, bool $done, Actor $actor): void
    {
        $this->calls[] = 'setSetupDone';
    }

    public function addCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $this->calls[] = 'addCrewMember';
    }

    public function removeCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $this->calls[] = 'removeCrewMember';
    }

    public function markEntered(int $eventDayId, Actor $actor): void
    {
        $this->calls[] = 'markEntered';
    }

    public function markExited(int $eventDayId, Actor $actor): void
    {
        $this->calls[] = 'markExited';
    }

    public function markNoticeAsRead(int $noticeId, Actor $actor): void
    {
        $this->calls[] = 'markNoticeAsRead';
    }
}

// Tests for the Day 5 Proxy (no database needed).
class PatternsDay5Test extends TestCase
{
    private FakeLogisticsService $fake;

    private LogisticsServiceProxy $proxy;

    protected function setUp(): void
    {
        // Start every test with an empty log that is not saved anywhere.
        $logger = ActivityLogger::getInstance();
        $logger->clear();
        $logger->setWriter(null);

        $this->fake = new FakeLogisticsService;
        // The last argument says "every event day belongs to sponsor 7", so no database is needed.
        $this->proxy = new LogisticsServiceProxy($this->fake, new AccessGuard($logger), fn (int $dayId) => 7);
    }

    private function actor(Team $team): Actor
    {
        return new Actor(1, 'Someone', $team);
    }

    public function test_provision_may_plan_and_record_arrivals(): void
    {
        $provision = $this->actor(Team::Provision);

        $this->proxy->setLocation(1, BoothLocation::NacFront, $provision);
        $this->proxy->setSetupDone(1, true, $provision);
        $this->proxy->addCrewMember(7, 3, $provision);
        $this->proxy->markEntered(1, $provision);
        $this->proxy->markExited(1, $provision);

        $this->assertSame(['setLocation', 'setSetupDone', 'addCrewMember', 'markEntered', 'markExited'], $this->fake->calls);
    }

    public function test_the_coordinator_may_step_in(): void
    {
        $this->proxy->addCrewMember(7, 3, $this->actor(Team::Coordinator));

        $this->assertSame(['addCrewMember'], $this->fake->calls);
    }

    public function test_corporate_may_not_plan_setup(): void
    {
        $this->expectException(AccessDenied::class);

        $this->proxy->setLocation(1, BoothLocation::NacFront, $this->actor(Team::Corporate));
    }

    public function test_admin_may_not_record_arrivals(): void
    {
        try {
            $this->proxy->markEntered(1, $this->actor(Team::Admin));
            $this->fail('The proxy should have blocked this.');
        } catch (AccessDenied $e) {
            $this->assertSame([], $this->fake->calls);   // the real service was never reached
        }
    }

    public function test_a_blocked_attempt_names_the_sponsor_in_the_log(): void
    {
        try {
            $this->proxy->markExited(1, $this->actor(Team::Corporate));
        } catch (AccessDenied $e) {
            // expected: the point of this test is the log entry below
        }

        $entry = ActivityLogger::getInstance()->entries()[0];
        $this->assertSame('access_denied', $entry['action']);
        $this->assertSame(7, $entry['sponsorId']);
    }

    public function test_only_provision_and_the_coordinator_may_mark_notices_read(): void
    {
        $this->proxy->markNoticeAsRead(1, $this->actor(Team::Provision));
        $this->assertSame(['markNoticeAsRead'], $this->fake->calls);

        $this->expectException(AccessDenied::class);
        $this->proxy->markNoticeAsRead(1, $this->actor(Team::Admin));
    }

    public function test_there_are_six_locations_for_the_drop_down(): void
    {
        $this->assertSame(
            ['NAC-Front', 'NAC-Middle', 'NAC-Back', 'SAC-Front', 'SAC-Middle', 'SAC-Back'],
            BoothLocation::options()
        );
    }
}
