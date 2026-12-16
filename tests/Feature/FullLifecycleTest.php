<?php

namespace Tests\Feature;

use App\Enums\Stage;
use App\Models\ActivityLog;
use App\Models\Sponsor;
use App\Patterns\Proxy\AccessDenied;
use App\Services\Services;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSponsors;
use Tests\TestCase;

// Follows one sponsor through the whole life, using the real services.
class FullLifecycleTest extends TestCase
{
    use BuildsSponsors;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_a_sponsor_goes_from_negotiation_to_completed_through_every_team(): void
    {
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();

        // Corporate, Admin and Provision do their parts.
        $id = $this->sponsorReady();
        $this->assertSame(Stage::Ready, Sponsor::findOrFail($id)->stage);

        // Event days: every day enters and leaves.
        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $logistics->markEntered($day->id, $provision);
            $logistics->markExited($day->id, $provision);
        }

        $this->assertSame(Stage::Completed, Sponsor::findOrFail($id)->stage);

        // Every stage change was logged, and each next team was told.
        $this->assertGreaterThanOrEqual(5, ActivityLog::where('sponsor_id', $id)->where('action', 'stage_changed')->count());

        foreach (['admin', 'provision', 'coordinator', 'corporate'] as $team) {
            $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => $team]);
        }
    }

    public function test_a_blocked_attempt_is_recorded_and_changes_nothing(): void
    {
        $id = $this->sponsorAtApproval();

        try {
            Services::approvals()->claimSponsor($id, $this->actorFor('corporate'));
            $this->fail('A Corporate member must not be able to claim a sponsor.');
        } catch (AccessDenied $e) {
            // expected
        }

        $this->assertNull(Sponsor::findOrFail($id)->adminOwnerAssignment());
        $this->assertDatabaseHas('activity_logs', ['sponsor_id' => $id, 'action' => 'access_denied']);
    }
}
