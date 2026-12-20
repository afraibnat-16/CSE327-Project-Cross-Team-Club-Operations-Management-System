<?php

namespace Tests\Feature;

use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

// The Assign tasks screen (PDF page 13), tested on the seeded demo data.
class CoordinatorAssignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('team', 'coordinator')->firstOrFail());
    }

    private function load(string $email): int
    {
        $user = User::where('email', $email)->firstOrFail();
        $row = collect(Volt::test('coordinator.assign')->viewData('workload'))->first(fn ($item) => $item['user']->id === $user->id);

        return $row['count'];
    }

    public function test_the_page_lists_unassigned_work_and_every_members_workload(): void
    {
        Volt::test('coordinator.assign')
            ->assertSee('Unassigned work')
            ->assertSee('Meghna Bank')                       // finalized, no Admin owner
            ->assertSee('Approvals and gate passes')
            ->assertSee('Shwapno')                           // Logistics, no crew
            ->assertSee('Setup crew')
            ->assertSee('Workload')
            ->assertSee('Tasnim Rahman')
            ->assertSee('Imran Kabir');
    }

    public function test_assigning_an_admin_member_takes_the_card_away_and_grows_the_bar(): void
    {
        $sponsor = Sponsor::where('organization_name', 'Meghna Bank')->firstOrFail();
        $tasnim = User::where('email', 'admin@captrack.test')->firstOrFail();
        $before = $this->load('admin@captrack.test');

        Volt::test('coordinator.assign')
            ->set('choice.admin-'.$sponsor->id, $tasnim->id)
            ->call('assignAdmin', $sponsor->id)
            ->assertSet('errorMessage', '')
            ->assertDontSee('Choose Admin member for Meghna Bank');

        $this->assertNotNull($sponsor->fresh()->adminOwnerAssignment());
        $this->assertSame($before + 1, $this->load('admin@captrack.test'));
    }

    public function test_assigning_a_provision_member_adds_a_crew_member(): void
    {
        $sponsor = Sponsor::where('organization_name', 'Shwapno')->firstOrFail();
        $imran = User::where('email', 'provision2@captrack.test')->firstOrFail();

        Volt::test('coordinator.assign')
            ->set('choice.crew-'.$sponsor->id, $imran->id)
            ->call('assignCrew', $sponsor->id)
            ->assertSet('errorMessage', '');

        $this->assertSame(1, $sponsor->crew()->where('user_id', $imran->id)->count());
        $this->assertSame(0, Sponsor::needsCrew()->where('id', $sponsor->id)->count());
    }

    public function test_assigning_without_choosing_a_member_shows_a_message(): void
    {
        $sponsor = Sponsor::where('organization_name', 'Meghna Bank')->firstOrFail();

        Volt::test('coordinator.assign')
            ->call('assignAdmin', $sponsor->id)
            ->assertSee('Choose a member first.');
    }

    public function test_choosing_a_member_of_the_wrong_team_shows_the_service_message(): void
    {
        $sponsor = Sponsor::where('organization_name', 'Meghna Bank')->firstOrFail();
        $provision = User::where('email', 'provision@captrack.test')->firstOrFail();

        Volt::test('coordinator.assign')
            ->set('choice.admin-'.$sponsor->id, $provision->id)
            ->call('assignAdmin', $sponsor->id)
            ->assertSee('Please choose a member of the Admin team.');
    }
}
