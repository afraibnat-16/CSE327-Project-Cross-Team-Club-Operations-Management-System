<?php

namespace Tests\Feature;

use App\Models\EventDay;
use App\Models\Notice;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

// The Provision dashboard (PDF page 8), tested on the seeded demo data.
class ProvisionDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function provision(): User
    {
        return User::where('team', 'provision')->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_the_dashboard_shows_cards_map_and_needs_action(): void
    {
        $this->actingAs($this->provision());

        Volt::test('provision.dashboard')
            ->assertSee('Booths to plan')
            ->assertSee('Spots chosen')
            ->assertSee('Setup crew missing')
            ->assertSee('Setups done')
            ->assertSee('Second-floor arena')
            ->assertSee('NAC-Front')
            ->assertSee('SAC-Back')
            ->assertSee('Shwapno has no setup crew');
    }

    public function test_tapping_a_spot_and_choosing_a_booth_saves_the_spot(): void
    {
        $this->actingAs($this->provision());
        $day = Sponsor::where('organization_name', 'Shwapno')->firstOrFail()->eventDays()->firstOrFail();

        Volt::test('provision.dashboard')
            ->call('toggleSpot', 'NAC-Back')
            ->assertSee('Put a booth in NAC-Back')
            ->call('assignSpot', $day->id, 'NAC-Back')
            ->assertSet('errorMessage', '');

        $this->assertSame('NAC-Back', $day->fresh()->location);
    }

    public function test_a_refused_action_shows_a_message_instead_of_failing(): void
    {
        $this->actingAs($this->provision());
        // Grameenphone is already Ready, so this is allowed; Daraz is On campus, so it is refused.
        $day = EventDay::where('sponsor_id', Sponsor::where('organization_name', 'Daraz')->value('id'))->firstOrFail();

        Volt::test('provision.dashboard')
            ->call('assignSpot', $day->id, 'NAC-Back')
            ->assertSee('Setup can only be planned');
    }

    public function test_a_notice_can_be_marked_as_read(): void
    {
        $this->actingAs($this->provision());
        $notice = Notice::create(['team' => 'provision', 'sponsor_id' => Sponsor::firstOrFail()->id, 'message' => 'Check the shade order']);

        Volt::test('provision.dashboard')
            ->assertSee('Check the shade order')
            ->call('markAsRead', $notice->id)
            ->assertDontSee('Check the shade order');

        $this->assertNotNull($notice->fresh()->read_at);
    }
}
