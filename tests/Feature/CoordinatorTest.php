<?php

namespace Tests\Feature;

use App\Models\Sponsor;
use App\Services\Services;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSponsors;
use Tests\TestCase;

// Database tests for what the Coordinator screens rely on.
class CoordinatorTest extends TestCase
{
    use BuildsSponsors;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_the_member_who_creates_a_sponsor_is_its_corporate_owner(): void
    {
        $id = $this->sponsorAtApproval();
        $corporate = $this->actorFor('corporate');

        $this->assertDatabaseHas('assignments', [
            'sponsor_id' => $id, 'user_id' => $corporate->id, 'team' => 'corporate', 'duty' => 'owner',
        ]);
    }

    public function test_the_coordinator_can_add_a_crew_member_to_a_sponsor(): void
    {
        $id = $this->sponsorInLogistics();
        $coordinator = $this->actorFor('coordinator');
        $provision = $this->actorFor('provision');

        Services::logistics()->addCrewMember($id, $provision->id, $coordinator);

        $this->assertDatabaseHas('assignments', [
            'sponsor_id' => $id, 'user_id' => $provision->id, 'duty' => 'crew', 'how' => 'assigned', 'assigned_by' => $coordinator->id,
        ]);
    }

    public function test_a_sponsor_with_no_admin_owner_counts_as_unclaimed(): void
    {
        $id = $this->sponsorAtApproval();

        $this->assertNull(Sponsor::findOrFail($id)->adminOwnerAssignment());
    }
}
