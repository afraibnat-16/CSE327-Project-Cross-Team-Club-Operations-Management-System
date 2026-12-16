<?php

namespace Tests\Feature;

use App\Enums\Stage;
use App\Models\EventDay;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

// The Event day screen (PDF page 10), tested on the seeded demo data.
class ProvisionEventDayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'provision@captrack.test')->firstOrFail());
    }

    private function dayOf(string $name, string $date): EventDay
    {
        return Sponsor::where('organization_name', $name)->firstOrFail()
            ->eventDays()->whereDate('event_date', $date)->firstOrFail();
    }

    public function test_the_page_shows_the_booths_expected_on_the_selected_date(): void
    {
        Volt::test('provision.event-day')
            ->call('selectDate', '2026-12-08')
            ->assertSee('Booths expected today')
            ->assertSee('On campus now')
            ->assertSee('Not arrived yet')
            ->assertSee('Daraz')            // On campus
            ->assertSee('Bengal Books')     // Completed, shown as Left
            ->assertDontSee('Shwapno')      // still in Logistics
            ->assertSee('Mark exited');
    }

    public function test_marking_entered_moves_a_ready_booth_to_on_campus(): void
    {
        $day = $this->dayOf('Grameenphone', '2026-12-11');

        Volt::test('provision.event-day')
            ->call('selectDate', '2026-12-11')
            ->assertSee('Mark entered')
            ->call('markEntered', $day->id)
            ->assertSet('errorMessage', '')
            ->assertSee('Mark exited');

        $this->assertSame(Stage::OnCampus, Sponsor::where('organization_name', 'Grameenphone')->firstOrFail()->stage);

        // Leaving on its only day completes the booth.
        Volt::test('provision.event-day')->call('selectDate', '2026-12-11')->call('markExited', $day->id)->assertSet('errorMessage', '');
        $this->assertSame(Stage::Completed, Sponsor::where('organization_name', 'Grameenphone')->firstOrFail()->stage);
    }

    public function test_exiting_before_entering_shows_a_message(): void
    {
        $day = $this->dayOf('Grameenphone', '2026-12-11');

        Volt::test('provision.event-day')
            ->call('markExited', $day->id)
            ->assertSee('Mark this booth as entered before marking it as exited.');
    }

    public function test_a_missing_entry_pass_shows_a_message(): void
    {
        $day = $this->dayOf('Grameenphone', '2026-12-11');
        $day->update(['entry_pass' => false]);

        Volt::test('provision.event-day')
            ->call('markEntered', $day->id)
            ->assertSee('The entry pass for this day has not been issued.');

        $this->assertNull($day->fresh()->arrived_at);
    }
}
