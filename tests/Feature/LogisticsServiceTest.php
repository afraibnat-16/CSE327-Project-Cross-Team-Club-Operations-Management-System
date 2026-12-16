<?php

namespace Tests\Feature;

use App\Enums\BoothLocation;
use App\Enums\Stage;
use App\Models\Notice;
use App\Models\Sponsor;
use App\Services\Services;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSponsors;
use Tests\TestCase;

// End-to-end tests for the Provision team's work: real proxy, service, observers and database.
class LogisticsServiceTest extends TestCase
{
    use BuildsSponsors;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_setup_cannot_be_planned_before_student_affairs_approves(): void
    {
        $id = $this->sponsorAtApproval();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $this->expectException(DomainException::class);

        Services::logistics()->setLocation($day->id, BoothLocation::NacFront, $this->actorFor('provision'));
    }

    public function test_a_day_cannot_be_marked_set_up_without_a_spot_and_a_crew(): void
    {
        $id = $this->sponsorInLogistics();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $this->expectException(DomainException::class);

        Services::logistics()->setSetupDone($day->id, true, $this->actorFor('provision'));
    }

    public function test_only_a_provision_member_can_join_the_crew(): void
    {
        $id = $this->sponsorInLogistics();
        $admin = $this->actorFor('admin');

        $this->expectException(DomainException::class);

        Services::logistics()->addCrewMember($id, $admin->id, $this->actorFor('provision'));
    }

    public function test_setup_arranged_turns_on_only_when_every_day_is_set_up(): void
    {
        $id = $this->sponsorInLogistics();
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();
        $days = Sponsor::findOrFail($id)->eventDays;

        $logistics->addCrewMember($id, $provision->id, $provision);
        $logistics->setLocation($days[0]->id, BoothLocation::NacBack, $provision);
        $logistics->setSetupDone($days[0]->id, true, $provision);

        // Only one of the two days is done, so the booth is not arranged yet.
        $this->assertFalse((bool) Sponsor::findOrFail($id)->setup_arranged);

        $logistics->setLocation($days[1]->id, BoothLocation::NacBack, $provision);
        $logistics->setSetupDone($days[1]->id, true, $provision);

        $this->assertTrue((bool) Sponsor::findOrFail($id)->setup_arranged);
    }

    public function test_the_last_crew_member_cannot_leave_while_a_day_is_set_up(): void
    {
        $id = $this->sponsorInLogistics();
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $logistics->addCrewMember($id, $provision->id, $provision);
        $logistics->setLocation($day->id, BoothLocation::NacBack, $provision);
        $logistics->setSetupDone($day->id, true, $provision);

        try {
            $logistics->removeCrewMember($id, $provision->id, $provision);
            $this->fail('The last crew member should not be removable.');
        } catch (DomainException $e) {
            $this->assertSame(1, Sponsor::findOrFail($id)->crew()->count());
        }

        // Once the day is marked not set up, the member can leave.
        $logistics->setSetupDone($day->id, false, $provision);
        $logistics->removeCrewMember($id, $provision->id, $provision);

        $this->assertSame(0, Sponsor::findOrFail($id)->crew()->count());
    }

    public function test_provision_can_mark_its_notice_as_read(): void
    {
        $notice = Notice::create(['team' => 'provision', 'sponsor_id' => Sponsor::firstOrFail()->id, 'message' => 'Hello']);

        Services::logistics()->markNoticeAsRead($notice->id, $this->actorFor('provision'));

        $this->assertNotNull($notice->fresh()->read_at);
    }

    public function test_finishing_setup_and_approvals_moves_the_sponsor_to_ready(): void
    {
        $id = $this->sponsorReady();

        $this->assertSame(Stage::Ready, Sponsor::findOrFail($id)->stage);
        $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => 'coordinator']);
    }

    public function test_a_booth_cannot_enter_before_it_is_ready(): void
    {
        $id = $this->sponsorInLogistics();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $this->expectException(DomainException::class);

        Services::logistics()->markEntered($day->id, $this->actorFor('provision'));
    }

    public function test_entering_moves_the_sponsor_to_on_campus(): void
    {
        $id = $this->sponsorReady();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        Services::logistics()->markEntered($day->id, $this->actorFor('provision'));

        $this->assertSame(Stage::OnCampus, Sponsor::findOrFail($id)->stage);
        $this->assertNotNull($day->fresh()->arrived_at);
    }

    public function test_a_booth_cannot_exit_before_it_has_entered(): void
    {
        $id = $this->sponsorReady();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $this->expectException(DomainException::class);

        Services::logistics()->markExited($day->id, $this->actorFor('provision'));
    }

    public function test_the_sponsor_is_completed_when_every_day_has_entered_and_exited(): void
    {
        $id = $this->sponsorReady();
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();

        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $logistics->markEntered($day->id, $provision);
            $logistics->markExited($day->id, $provision);
        }

        $this->assertSame(Stage::Completed, Sponsor::findOrFail($id)->stage);
        $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => 'corporate']);
    }
}
