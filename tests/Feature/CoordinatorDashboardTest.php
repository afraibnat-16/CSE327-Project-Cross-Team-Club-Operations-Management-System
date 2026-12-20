<?php

namespace Tests\Feature;

use App\Enums\Team;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

// The Coordinator dashboard (PDF page 11), tested on the seeded demo data.
class CoordinatorDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('team', 'coordinator')->firstOrFail());
    }

    public function test_the_pipeline_counts_sponsors_at_each_step(): void
    {
        $counts = collect(Volt::test('coordinator.dashboard')->viewData('pipeline'))->pluck('count', 'label');

        $this->assertSame(1, $counts['In negotiation']);      // Kite Coffee
        $this->assertSame(2, $counts['Waiting for Admin']);   // Meghna Bank, Pathao (no Admin owner)
        $this->assertSame(0, $counts['Getting approvals']);
        $this->assertSame(1, $counts['Setup planning']);      // Shwapno
        $this->assertSame(2, $counts['Ready']);               // Grameenphone (Ready) + Daraz (On campus)
        $this->assertSame(1, $counts['Cancelled']);
    }

    public function test_attention_lists_unclaimed_sponsors_and_missing_crews(): void
    {
        Volt::test('coordinator.dashboard')
            ->assertSee('Meghna Bank unclaimed for')
            ->assertSee('Shwapno has no setup crew')
            ->assertSee('See all booths')
            ->assertSee('Needs help')
            ->assertSee('CAP Force overview');
    }

    public function test_a_rejected_approval_shows_its_reason(): void
    {
        $sponsor = Sponsor::where('organization_name', 'Meghna Bank')->firstOrFail();
        $sponsor->approvals()->where('office', 'ops_management')->update(['status' => 'rejected', 'remarks' => 'Missing the item list']);

        Volt::test('coordinator.dashboard')
            ->assertSee('Meghna Bank: O&amp;M rejected', false)
            ->assertSee('Reason: Missing the item list');
    }

    public function test_a_blocked_attempt_shows_in_recent_activity(): void
    {
        $corporate = User::where('team', 'corporate')->firstOrFail();

        try {
            Services::approvals()->claimSponsor(Sponsor::firstOrFail()->id, new Actor($corporate->id, $corporate->name, Team::Corporate));
        } catch (AccessDenied $e) {
            // expected: the refused attempt is what the dashboard should show
        }

        Volt::test('coordinator.dashboard')
            ->assertSee('Recent activity')
            ->assertSee('blocked')
            ->assertSee('corporate tried: claimSponsor');
    }
}
