<?php

namespace Tests\Feature;

use App\Enums\Office;
use App\Enums\Stage;
use App\Enums\Team;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Builder\SponsorBuilder;
use App\Patterns\Support\Actor;
use App\Services\Services;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Exercises Admin approvals, assignments, and gate passes against the database. */
class ApprovalServiceTest extends TestCase
{
    use RefreshDatabase;

    private Actor $corporate;

    private Actor $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->corporate = $this->actorFor('corporate');
        $this->admin = $this->actorFor('admin');
    }

    private function actorFor(string $team): Actor
    {
        $user = User::where('team', $team)->firstOrFail();

        return new Actor($user->id, $user->name, Team::from($team));
    }

    // Create a finalized sponsor with two event dates and all current required fields.
    private function sponsorAtApproval(): int
    {
        $data = (new SponsorBuilder)->name('Test Co')->contact('Rafi', '01700000000', 'rafi@example.com')
            ->amount(50000)->items('Test materials')->build();
        $data['setup_needs'] = 'One table';
        $data['representative'] = ['name' => 'Rafi', 'phone' => '01700000000'];
        $id = Services::sponsors()->createSponsor($data, $this->corporate);
        Sponsor::findOrFail($id)->eventDays()->createMany([
            ['event_date' => '2026-12-08'], ['event_date' => '2026-12-09'],
        ]);
        Services::sponsors()->finalizeDeal($id, $this->corporate);

        return $id;
    }

    // Approve both university offices so gate passes can be issued.
    private function approveBoth(int $id): void
    {
        $service = Services::approvals();
        $service->claimSponsor($id, $this->admin);
        $service->submitApproval($id, Office::StudentAffairs, null, $this->admin);
        $service->decideApproval($id, Office::StudentAffairs, true, null, $this->admin);
        $service->submitApproval($id, Office::OpsManagement, null, $this->admin);
        $service->decideApproval($id, Office::OpsManagement, true, null, $this->admin);
    }

    public function test_an_admin_member_can_claim_a_finalized_sponsor(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);
        $this->assertDatabaseHas('assignments', [
            'sponsor_id' => $id, 'user_id' => $this->admin->id, 'team' => 'admin', 'duty' => 'owner', 'how' => 'self',
        ]);
    }

    public function test_a_sponsor_cannot_be_claimed_twice(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);
        $this->expectException(DomainException::class);
        Services::approvals()->claimSponsor($id, $this->admin);
    }

    public function test_an_admin_who_does_not_own_the_sponsor_is_refused(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);
        $other = User::factory()->create(['team' => 'admin']);
        $this->expectException(DomainException::class);
        Services::approvals()->submitApproval($id, Office::StudentAffairs, null, new Actor($other->id, $other->name, Team::Admin));
    }

    public function test_ops_management_cannot_be_submitted_before_student_affairs_is_approved(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);
        $this->expectException(DomainException::class);
        Services::approvals()->submitApproval($id, Office::OpsManagement, null, $this->admin);
    }

    public function test_student_affairs_approval_moves_sponsor_to_logistics_and_notifies_provision(): void
    {
        $id = $this->sponsorAtApproval();
        $service = Services::approvals();
        $service->claimSponsor($id, $this->admin);
        $service->submitApproval($id, Office::StudentAffairs, 'SA-77', $this->admin);
        $service->decideApproval($id, Office::StudentAffairs, true, null, $this->admin);
        $this->assertSame(Stage::Logistics, Sponsor::findOrFail($id)->stage);
        $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => 'provision']);
    }

    public function test_rejection_keeps_stage_and_notifies_corporate(): void
    {
        $id = $this->sponsorAtApproval();
        $service = Services::approvals();
        $service->claimSponsor($id, $this->admin);
        $service->submitApproval($id, Office::StudentAffairs, null, $this->admin);
        $service->decideApproval($id, Office::StudentAffairs, false, 'Form incomplete', $this->admin);
        $this->assertSame(Stage::Approval, Sponsor::findOrFail($id)->stage);
        $this->assertDatabaseHas('approvals', ['sponsor_id' => $id, 'office' => 'student_affairs', 'status' => 'rejected']);
        $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => 'corporate']);
    }

    public function test_gate_passes_stay_locked_until_ops_management_approves(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);
        $dayId = Sponsor::findOrFail($id)->eventDays()->firstOrFail()->id;
        $this->expectException(DomainException::class);
        Services::approvals()->markGatePass($id, $dayId, 'entry', $this->admin);
    }

    public function test_gate_pass_approval_completes_when_every_day_has_both_passes(): void
    {
        $id = $this->sponsorAtApproval();
        $this->approveBoth($id);
        $service = Services::approvals();
        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $service->markGatePass($id, $day->id, 'entry', $this->admin);
            $service->markGatePass($id, $day->id, 'exit', $this->admin);
        }
        $this->assertDatabaseHas('approvals', ['sponsor_id' => $id, 'office' => 'security_gate_pass', 'status' => 'approved']);
    }

    public function test_the_coordinator_can_assign_a_sponsor_to_an_admin_member(): void
    {
        $id = $this->sponsorAtApproval();
        $coordinator = $this->actorFor('coordinator');
        Services::approvals()->assignSponsor($id, $this->admin->id, $coordinator);
        $this->assertDatabaseHas('assignments', ['sponsor_id' => $id, 'user_id' => $this->admin->id, 'how' => 'assigned']);
    }
}
