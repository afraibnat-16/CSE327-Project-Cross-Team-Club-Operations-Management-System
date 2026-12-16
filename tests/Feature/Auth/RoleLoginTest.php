<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

// The splash screen and the "sign in as" login page.
class RoleLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_the_splash_and_members_go_straight_home(): void
    {
        $this->seed();

        $this->get('/')->assertOk()->assertSee('NSU ACM Student Chapter')->assertSee('CAPTrack');
        $this->actingAs(User::where('team', 'admin')->first())->get('/')->assertRedirect('/admin');
    }

    public function test_the_login_page_offers_the_four_teams(): void
    {
        $this->get('/login')->assertOk()->assertSee('Corporate')->assertSee('Admin')->assertSee('Provision')->assertSee('Coordinator');
    }

    public function test_each_team_signs_in_to_its_own_home(): void
    {
        $this->seed();

        foreach (['corporate' => '/corporate', 'admin' => '/admin', 'provision' => '/provision', 'coordinator' => '/coordinator'] as $team => $home) {
            Volt::test('auth.login')
                ->call('chooseRole', $team)
                ->set('email', "$team@captrack.test")
                ->set('password', 'password')
                ->call('login')
                ->assertRedirect($home);
            auth()->logout();
        }
    }

    public function test_an_account_of_another_team_is_refused(): void
    {
        $this->seed();

        Volt::test('auth.login')
            ->call('chooseRole', 'admin')
            ->set('email', 'corporate@captrack.test')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }
}
