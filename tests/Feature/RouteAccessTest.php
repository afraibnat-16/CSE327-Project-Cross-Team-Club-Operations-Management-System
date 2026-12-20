<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Checks who may open which team's pages.
class RouteAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    private function member(string $team): User
    {
        return User::where('team', $team)->firstOrFail();
    }

    public function test_each_team_can_open_its_own_home(): void
    {
        foreach (['corporate' => '/corporate', 'admin' => '/admin', 'provision' => '/provision', 'coordinator' => '/coordinator'] as $team => $url) {
            $this->actingAs($this->member($team))->get($url)->assertOk();
        }
    }

    public function test_a_member_is_sent_away_from_other_teams_pages(): void
    {
        foreach (['/admin', '/provision', '/coordinator'] as $url) {
            $this->actingAs($this->member('corporate'))->get($url)->assertRedirect();
        }

        foreach (['/corporate', '/provision', '/coordinator'] as $url) {
            $this->actingAs($this->member('admin'))->get($url)->assertRedirect();
        }
    }

    public function test_a_visitor_who_is_not_logged_in_is_sent_to_login(): void
    {
        foreach (['/corporate', '/admin', '/provision', '/coordinator'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_public_registration_is_gone(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
