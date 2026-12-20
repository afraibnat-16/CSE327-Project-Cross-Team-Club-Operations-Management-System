<?php

namespace Tests\Feature;

use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

// The Setup planning screen (PDF page 9), tested on the seeded demo data.
class ProvisionSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'provision@captrack.test')->firstOrFail());
    }

    private function sponsor(string $name): Sponsor
    {
        return Sponsor::where('organization_name', $name)->firstOrFail();
    }

    public function test_only_booths_approved_by_student_affairs_are_listed(): void
    {
        Volt::test('provision.setup')
            ->assertSee('Shwapno')
            ->assertSee('Grameenphone')
            ->assertDontSee('Kite Coffee')      // Negotiation
            ->assertDontSee('Meghna Bank')      // Approval
            ->assertDontSee('Fresh Juice Co.')  // Cancelled
            ->assertSee('No crew')
            ->assertSee('Set up');
    }

    public function test_the_booth_in_the_url_is_shown_on_the_right(): void
    {
        $sponsor = $this->sponsor('Grameenphone');

        Volt::test('provision.setup', ['sponsor' => $sponsor->id])
            ->assertSee('needs electricity')
            ->assertSee('Setup crew')
            ->assertSee('What they need');
    }

    public function test_a_logistics_booth_lists_what_is_still_needed(): void
    {
        Volt::test('provision.setup', ['sponsor' => $this->sponsor('Shwapno')->id])
            ->assertSee('Still needed to be Ready')
            ->assertSee('Booth setup arranged');
    }

    public function test_crew_spot_and_done_can_be_changed_and_the_booth_becomes_ready(): void
    {
        $sponsor = $this->sponsor('Shwapno');
        $day = $sponsor->eventDays()->firstOrFail();
        $imran = User::where('email', 'provision2@captrack.test')->firstOrFail();

        // Shwapno already has Student Affairs, O&M and gate passes, so setup is the last step.
        Volt::test('provision.setup', ['sponsor' => $sponsor->id])
            ->call('addCrew', $sponsor->id, $imran->id)
            ->assertSee('Imran Kabir')
            ->call('setSpot', $day->id, 'NAC-Back')
            ->call('setDone', $day->id, true)
            ->assertSet('errorMessage', '');

        $this->assertSame('Ready', $sponsor->fresh()->stage->label());
    }

    public function test_marking_done_without_a_crew_shows_a_message(): void
    {
        $sponsor = $this->sponsor('Shwapno');
        $day = $sponsor->eventDays()->firstOrFail();

        Volt::test('provision.setup', ['sponsor' => $sponsor->id])
            ->call('setDone', $day->id, true)
            ->assertSee('Add at least one setup crew member first.');
    }

    public function test_a_booth_that_has_arrived_is_read_only(): void
    {
        $sponsor = $this->sponsor('Daraz');   // On campus
        $day = $sponsor->eventDays()->firstOrFail();

        Volt::test('provision.setup', ['sponsor' => $sponsor->id])
            ->assertSee('can no longer be changed')
            ->call('setDone', $day->id, false)
            ->assertSee('Setup can only be planned');
    }
}
