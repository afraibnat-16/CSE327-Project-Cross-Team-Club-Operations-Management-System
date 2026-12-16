<?php

namespace Tests\Feature;

use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

// The All booths screen (PDF page 12), tested on the seeded demo data.
class CoordinatorBoothsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('team', 'coordinator')->firstOrFail());
    }

    public function test_the_tabs_show_how_many_booths_each_view_holds(): void
    {
        $counts = collect(Volt::test('coordinator.booths')->viewData('tabs'))->pluck('count', 'label');

        $this->assertSame(6, $counts['All finalized']);          // everything finalized and not cancelled
        $this->assertSame(2, $counts['Waiting for approval']);   // Meghna Bank, Pathao
        $this->assertSame(4, $counts['Approved']);               // Shwapno, Grameenphone, Daraz, Bengal Books
        $this->assertSame(2, $counts['Entering today']);         // Grameenphone, Daraz
    }

    public function test_each_row_shows_what_every_team_has_done(): void
    {
        Volt::test('coordinator.booths')
            ->assertSee('Read across a row')
            ->assertSee('Unclaimed')          // Meghna Bank has no Admin owner
            ->assertSee('Waiting for Admin')
            ->assertSee('No crew')            // Shwapno
            ->assertSee('Set up')             // Grameenphone
            ->assertDontSee('Kite Coffee')    // not finalized
            ->assertDontSee('Fresh Juice Co.'); // cancelled
    }

    public function test_a_tab_filters_the_table(): void
    {
        Volt::test('coordinator.booths')
            ->call('selectTab', 'waiting')
            ->assertSee('Meghna Bank')
            ->assertSee('Pathao')
            ->assertDontSee('Shwapno');
    }

    public function test_the_search_box_filters_by_name(): void
    {
        Volt::test('coordinator.booths')
            ->set('search', 'pathao')
            ->assertSee('Pathao')
            ->assertDontSee('Meghna Bank');
    }

    public function test_a_row_links_to_the_sponsor_page(): void
    {
        $sponsor = Sponsor::where('organization_name', 'Pathao')->firstOrFail();

        Volt::test('coordinator.booths')->assertSee('/corporate/sponsors/'.$sponsor->id);
    }
}
