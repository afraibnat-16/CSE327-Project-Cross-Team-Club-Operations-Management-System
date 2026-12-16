<?php

namespace Tests\Feature;

use App\Enums\Team;
use App\Models\User;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

// The Coordinator's Members screen and the member service behind it.
class CoordinatorMembersTest extends TestCase
{
    use RefreshDatabase;

    private User $coordinator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->coordinator = User::where('team', 'coordinator')->firstOrFail();
    }

    private function actor(User $user): Actor
    {
        return Actor::fromUser($user);
    }

    public function test_the_coordinator_can_open_the_page_and_others_cannot(): void
    {
        $this->actingAs($this->coordinator)->get('/coordinator/members')->assertOk();
        $this->actingAs(User::where('team', 'admin')->first())->get('/coordinator/members')->assertRedirect();
    }

    public function test_a_new_member_is_saved_and_verified(): void
    {
        $this->actingAs($this->coordinator);

        Volt::test('coordinator.members')
            ->set('name', 'New Person')->set('email', 'new@captrack.test')->set('password', 'password123')
            ->set('team', 'provision')->set('phone', '01700000000')
            ->call('add')
            ->assertSet('errorMessage', '');

        $member = User::where('email', 'new@captrack.test')->firstOrFail();
        $this->assertSame(Team::Provision, $member->team);
        $this->assertTrue($member->active);
        $this->assertNotNull($member->email_verified_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'member_added']);
    }

    public function test_a_duplicate_email_or_short_password_is_refused(): void
    {
        $this->actingAs($this->coordinator);
        $page = Volt::test('coordinator.members')
            ->set('name', 'Dup')->set('email', $this->coordinator->email)->set('password', 'password123')->call('add');
        $page->assertSet('errorMessage', 'A member with this email already exists.');

        $page->set('email', 'short@captrack.test')->set('password', 'abc')->call('add')
            ->assertSet('errorMessage', 'The password must be at least 8 characters.');
        $this->assertDatabaseMissing('users', ['email' => 'short@captrack.test']);
    }

    public function test_only_the_coordinator_may_add_members(): void
    {
        $admin = User::where('team', 'admin')->firstOrFail();

        $this->expectException(AccessDenied::class);
        try {
            Services::members()->addMember('X', 'x@captrack.test', 'password123', Team::Admin, null, $this->actor($admin));
        } finally {
            $this->assertDatabaseMissing('users', ['email' => 'x@captrack.test']);
            $this->assertDatabaseHas('activity_logs', ['action' => 'access_denied']);
        }
    }

    public function test_a_switched_off_member_cannot_log_in_or_be_assigned(): void
    {
        $admin = User::where('team', 'admin')->firstOrFail();
        Services::members()->setActive($admin->id, false, $this->actor($this->coordinator));

        $this->assertFalse($admin->fresh()->active);
        Volt::test('auth.login')->set('email', $admin->email)->set('password', 'password')->call('login')
            ->assertHasErrors('email');
        $this->assertGuest();

        $this->expectException(\DomainException::class);
        Services::approvals()->assignSponsor(1, $admin->id, $this->actor($this->coordinator));
    }

    public function test_a_coordinator_cannot_switch_themselves_off(): void
    {
        $this->expectException(\DomainException::class);
        Services::members()->setActive($this->coordinator->id, false, $this->actor($this->coordinator));
    }

    public function test_a_member_with_work_cannot_change_team(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('already has work');

        // The seeded Corporate member owns sponsors, so the team change is refused.
        $corporate = User::where('team', 'corporate')->firstOrFail();
        Services::members()->updateMember($corporate->id, $corporate->name, null, Team::Admin, $this->actor($this->coordinator));
    }
}
