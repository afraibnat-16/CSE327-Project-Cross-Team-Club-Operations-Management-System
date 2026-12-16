# DAY 6: Coordinator — the overview, all booths and assigning work

> **Instructions for the AI assistant (Claude Code or any other).** Read `CLAUDE.md` and the "Project context" section below first. Work on ONE step at a time. When a step says "create" or "replace", use exactly the files and contents shown (do not rename, restructure or add features). Add short plain-language comments to everything you write: one comment above each class and each non-obvious method (comments only, never change what the code does). After each step: run `php -l` on every PHP file you touched, tell me what you did in plain words, and STOP. Wait for me to say "next". Do not commit or push unless I ask. Run `vendor/bin/pint` only in the last step. Do not touch any file not named in the step, except where a step says to check or fix something specific.
>
> **If a name in this file does not match the real code** (a column, a relationship, a class), do not guess silently. Fix the name in the code YOU are writing, keep the real code's name, and tell me exactly what differed. The code in this file was written without being able to open the repository, so small naming differences are expected.

## Project context (read this first)

CAPTrack is the CSE327 (Software Engineering, NSU, Fall 2026) project: an internal web app for the NSU ACM Student Chapter's CAP Force (Corporate, Admin, Provision teams plus a Coordinator) to track each sponsor from the first deal conversation to the end of the event (8 to 12 December 2026).

- Stack: Laravel (PHP 8.3, Livewire starter kit), Blade + Tailwind, SQLite locally, PHPUnit, Pint. Repo: https://github.com/afraibnat-16/CSE327-Project-Cross-Team-Club-Operations-Management-System (one laptop, Afra's).
- The instructor requires design patterns to be **hand-written from scratch** in `app/Patterns/`. Do NOT use Laravel Events, Policies, `app()->singleton()` or Laravel Facades for the pattern parts.
- A "member" is a row in the `users` table with a `team` (`corporate`, `admin`, `provision`, `coordinator`; enum `App\Enums\Team`).
- Stages (enum `App\Enums\Stage`): Negotiation, Approval, Logistics, Ready, On campus, Completed, Cancelled. `Stage::owner()` says which team acts in each stage.
- Offices (enum `App\Enums\Office`): `StudentAffairs`, `OpsManagement` (Operations & Management, "O&M"), `GatePass` (Security Office).
- Design: `docs/ui-prototype/CAPTrack_UI_Prototype_v2.pdf`. Page 1 is the cover; **screen number N is on PDF page N+1**. Corporate = pages 2 to 4, Admin = pages 5 to 7 and Provision = pages 8 to 10 (all done), **Coordinator = pages 11 to 13**, page 14 = design notes.
- Colours: blue = navigation and actions, teal = done or approved, amber = waiting or needs action, red = cancelled only.

### What already exists (Days 1 to 5)

| Area | Where | What it does |
| --- | --- | --- |
| Singleton | `app/Patterns/Singleton/ActivityLogger` | One shared logger; `setWriter()` saves entries to `activity_logs` |
| Builder | `app/Patterns/Builder/SponsorBuilder` | Builds the data array for a new sponsor |
| Adapter | `app/Patterns/Adapter/SponsorData`, `EloquentSponsorAdapter`, `ArraySponsorData` | One standard shape for reading a sponsor (database or test array) |
| Composite | `app/Patterns/Composite/Check`, `CheckItem`, `CheckGroup`, `Checklists` | The checklist to leave each stage |
| Factory Method | `app/Patterns/Factory/ApprovalFactory` + 3 approval classes | `ApprovalFactory::make(Office)` gives the right approval object; each has `canSubmit(SponsorData)` |
| Facade | `app/Patterns/Facade/StageTracker`, `StageReport` | `evaluate()` returns next stage and what is missing; `stageAfterChecks()` |
| Observer | `app/Patterns/Observer/*` | `StageChangePublisher` tells `ActivityLogObserver` and `MemberNotifier` when a stage changes |
| Proxy | `app/Patterns/Proxy/*` | `SponsorServiceProxy` checks the member's team, then calls the real `SponsorService` |
| Wiring | `app/Services/Services.php` | `Services::sponsors()`, `approvals()` and `logistics()` build everything; screens only call these |
| Proxy (Admin) | `app/Patterns/Proxy/ApprovalService`, `ApprovalServiceProxy`, `AccessGuard` | Claim, assign (Coordinator only), submit and decide approvals, log gate passes |
| Proxy (Provision) | `app/Patterns/Proxy/LogisticsService`, `LogisticsServiceProxy` | Spot per event day, set up, crew, mark entered and exited |
| Stage mover | `app/Services/StageAdvancer` | After any change, recomputes the stage and notifies observers |
| Test helper | `tests/Concerns/BuildsSponsors` | Walks a sponsor to a chosen point (`sponsorAtApproval`, `sponsorInLogistics`, `sponsorReady`, ...) |
| Support | `app/Patterns/Support/Actor` | Who is acting: `Actor::fromUser(auth()->user())` |
| Tables | migrations | `users` (+team, phone), `sponsors`, `representatives`, `approvals`, `assignments`, `notes`, `event_days`, `activity_logs`, `notices` |

Screens exist for Corporate (`/corporate`), Admin (`/admin`) and Provision (`/provision`: dashboard with arena map, setup planning, event day), with a shared layout, a sidebar that depends on the team, and one team middleware that takes the allowed teams as parameters (`team:admin,coordinator`). Event days have a spot (`BoothLocation`), `setup_done`, entry and exit passes, `arrived_at` and `left_at`.

### Stage rules (already built into `Checklists`; do not change)

- Negotiation to Approval: deal finalized, agreed amount entered, a representative added.
- Approval to Logistics: Student Affairs approval received (only that).
- Logistics to Ready: setup arranged, O&M approval received, gate passes received.
- Ready to On campus: someone arrived. On campus to Completed: every event day has a departure.
- Approval chain: O&M can be submitted only after Student Affairs is approved. Gate passes are locked until O&M is approved.

### Rules for every screen (all days)

1. Livewire components and Tailwind only. No chart library, no JavaScript framework.
2. A screen NEVER writes to the database directly. Every change goes through a service from `App\Services\Services` with `Actor::fromUser(auth()->user())`.
3. If a service throws `AccessDenied` or `DomainException`, show its message in a red banner on the page. Never show a stack trace.
4. Match the PDF page for layout, wording and colours as closely as is reasonable. Keep each page to at most four blocks.
5. Follow the style of the Day 3 Livewire components (class-based or Volt) so all pages look and behave the same.

## Goal of Day 6

The Coordinator (Sabbir in the prototype) gets one view of all three teams: where every booth is, which team is holding it up, what nobody has taken, and who is overloaded. The Coordinator can hand unclaimed Admin work to an Admin member and unclaimed setup work to a Provision member. Nothing new happens to the workflow rules today; Day 6 is mostly a read-only overview plus two assignment actions that already exist in the services.

**No new pattern classes today.** The Coordinator view is built on the patterns that exist:

| Pattern | How Day 6 uses it |
| --- | --- |
| Adapter | `BoothSummary` reads a sponsor only through `SponsorData`, so the same code works on a database sponsor and on a test array |
| Facade | The overview and the "still needed" lines come from `StageTracker` |
| Proxy | `assignSponsor` (Admin work) is Coordinator-only in `ApprovalServiceProxy`; crew assignment goes through `LogisticsServiceProxy` |
| Singleton + Observer | The "Recent activity" block shows what `ActivityLogger` saved, including blocked attempts |

Business rules built in today:
- Only the Coordinator may assign Admin work (`assignSponsor`). The Coordinator may also add Provision crew members for any sponsor.
- Work is "unclaimed" for Admin when a finalized sponsor has no Admin owner. It is "needs attention" when it has been unclaimed for 2 days or more (use `sponsors.finalized_at`).
- "Active" work for the workload bars means sponsors whose stage is not Completed and not Cancelled.
- The Coordinator can also open every Corporate, Admin and Provision page (the team middleware already allows it). The Coordinator's own sidebar shows only its three items.

## Step 1: Check what exists

1. Confirm `assignments` has `user_id`, `team`, `duty`, `how`, `assigned_by`, `claimed_at` (Day 4 added the last three) and that the `Assignment` model has `user()` and `sponsor()` relationships. Add only what is missing and tell me.
2. Confirm `Services::approvals()` and `Services::logistics()` exist (Days 4 and 5).
3. Report back in one short list. Do not change anything else. Stop.

## Step 2: Corporate member is recorded as the sponsor's owner

The workload bars should include Corporate members, so a sponsor needs a Corporate owner. Edit `app/Patterns/Proxy/SponsorService.php`, method `createSponsor` only: inside the database transaction, right after the sponsor is created, add

```php
// The member who creates a sponsor is its Corporate owner (this feeds the Coordinator's workload bars).
$sponsor->assignments()->create([
    'user_id'    => $actor->id,
    'team'       => 'corporate',
    'duty'       => 'owner',
    'how'        => 'self',
    'claimed_at' => now(),
]);
```

and add `$actor` to the closure's `use (...)` list. Nothing else in the file changes. Stop.

## Step 3: BoothSummary (the read-model for the overview)

This small class turns a sponsor into the plain words shown in the "All booths" table. It reads a sponsor only through `SponsorData` (the Adapter), so it can be tested without a database.

Create `app/Services/BoothSummary.php`:

```php
<?php
namespace App\Services;

use App\Enums\Office;
use App\Enums\Stage;
use App\Patterns\Adapter\SponsorData;

/**
 * Turns a sponsor into the short words the Coordinator's table shows for each
 * team and for the booth overall. It only reads through SponsorData, so it
 * works the same for a database sponsor and for a test array.
 */
final class BoothSummary
{
    // What Corporate has done.
    public static function corporate(SponsorData $sponsor): string
    {
        if ($sponsor->stage() === Stage::Cancelled) {
            return 'Cancelled';
        }

        return $sponsor->dealFinalized() ? 'Done' : 'Negotiating';
    }

    // Where Admin is: unclaimed, or the first approval that is still open.
    public static function admin(SponsorData $sponsor, bool $claimed): string
    {
        if (! $sponsor->dealFinalized() || $sponsor->stage() === Stage::Cancelled) {
            return '–';
        }
        if (! $claimed) {
            return 'Unclaimed';
        }
        if ($sponsor->approvalStatus(Office::StudentAffairs) !== 'approved') {
            return 'Student Affairs';
        }
        if ($sponsor->approvalStatus(Office::OpsManagement) !== 'approved') {
            return 'O&M';
        }
        if ($sponsor->approvalStatus(Office::GatePass) !== 'approved') {
            return 'Gate pass';
        }

        return 'Done';
    }

    // Where Provision is: nothing to do yet, no crew, planning, or set up.
    public static function provision(SponsorData $sponsor, bool $hasCrew): string
    {
        return match ($sponsor->stage()) {
            Stage::Negotiation, Stage::Approval, Stage::Cancelled => '–',
            default => $sponsor->setupArranged() ? 'Set up' : ($hasCrew ? 'Planning' : 'No crew'),
        };
    }

    // The booth overall, in one phrase.
    public static function overall(SponsorData $sponsor, bool $claimed): string
    {
        return match ($sponsor->stage()) {
            Stage::Negotiation => 'In negotiation',
            Stage::Approval    => $claimed ? 'Approvals' : 'Waiting for Admin',
            default            => $sponsor->stage()->label(),
        };
    }
}
```

Create `tests/Unit/Patterns/BoothSummaryTest.php`:

```php
<?php
namespace Tests\Unit\Patterns;

use App\Enums\Stage;
use App\Patterns\Adapter\ArraySponsorData;
use App\Services\BoothSummary;
use PHPUnit\Framework\TestCase;

class BoothSummaryTest extends TestCase
{
    private function sponsor(array $data): ArraySponsorData
    {
        return new ArraySponsorData($data);
    }

    public function test_corporate_is_negotiating_until_the_deal_is_finalized(): void
    {
        $this->assertSame('Negotiating', BoothSummary::corporate($this->sponsor([])));
        $this->assertSame('Done', BoothSummary::corporate($this->sponsor(['deal_finalized' => true])));
        $this->assertSame('Cancelled', BoothSummary::corporate($this->sponsor(['stage' => Stage::Cancelled])));
    }

    public function test_admin_is_unclaimed_until_someone_takes_the_sponsor(): void
    {
        $sponsor = $this->sponsor(['deal_finalized' => true, 'stage' => Stage::Approval]);

        $this->assertSame('Unclaimed', BoothSummary::admin($sponsor, false));
        $this->assertSame('Student Affairs', BoothSummary::admin($sponsor, true));
    }

    public function test_admin_shows_the_first_open_approval(): void
    {
        $base = ['deal_finalized' => true, 'stage' => Stage::Logistics];

        $this->assertSame('O&M', BoothSummary::admin($this->sponsor($base + [
            'approvals' => ['student_affairs' => 'approved'],
        ]), true));

        $this->assertSame('Gate pass', BoothSummary::admin($this->sponsor($base + [
            'approvals' => ['student_affairs' => 'approved', 'ops_management' => 'approved'],
        ]), true));

        $this->assertSame('Done', BoothSummary::admin($this->sponsor($base + [
            'approvals' => ['student_affairs' => 'approved', 'ops_management' => 'approved', 'security_gate_pass' => 'approved'],
        ]), true));
    }

    public function test_admin_has_nothing_to_do_before_the_deal_is_finalized(): void
    {
        $this->assertSame('–', BoothSummary::admin($this->sponsor([]), false));
    }

    public function test_provision_waits_for_student_affairs(): void
    {
        $this->assertSame('–', BoothSummary::provision($this->sponsor(['stage' => Stage::Approval]), false));
    }

    public function test_provision_shows_no_crew_planning_or_set_up(): void
    {
        $logistics = ['stage' => Stage::Logistics];

        $this->assertSame('No crew', BoothSummary::provision($this->sponsor($logistics), false));
        $this->assertSame('Planning', BoothSummary::provision($this->sponsor($logistics), true));
        $this->assertSame('Set up', BoothSummary::provision($this->sponsor($logistics + ['setup_arranged' => true]), true));
    }

    public function test_overall_uses_the_stage_name_with_two_special_cases(): void
    {
        $this->assertSame('In negotiation', BoothSummary::overall($this->sponsor([]), false));
        $this->assertSame('Waiting for Admin', BoothSummary::overall($this->sponsor(['stage' => Stage::Approval]), false));
        $this->assertSame('Approvals', BoothSummary::overall($this->sponsor(['stage' => Stage::Approval]), true));
        $this->assertSame('Ready', BoothSummary::overall($this->sponsor(['stage' => Stage::Ready]), true));
    }
}
```

Create `tests/Feature/CoordinatorTest.php`:

```php
<?php
namespace Tests\Feature;

use App\Models\Sponsor;
use App\Services\Services;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSponsors;
use Tests\TestCase;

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
        $id        = $this->sponsorAtApproval();
        $corporate = $this->actorFor('corporate');

        $this->assertDatabaseHas('assignments', [
            'sponsor_id' => $id, 'user_id' => $corporate->id, 'team' => 'corporate', 'duty' => 'owner',
        ]);
    }

    public function test_the_coordinator_can_add_a_crew_member_to_a_sponsor(): void
    {
        $id          = $this->sponsorInLogistics();
        $coordinator = $this->actorFor('coordinator');
        $provision   = $this->actorFor('provision');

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
```

Run `php artisan test` and show me the full result. Expected: everything from Days 1 to 5 plus 7 + 3 = 10 new tests, all green. If anything fails because of a name that differs, fix the name in the real code and tell me what you changed. If anything else fails, show me the error and propose the smallest fix before changing code.

Suggested commit message when I ask: `Add BoothSummary and Corporate ownership`

## Part B: Coordinator screens (Steps 4 to 7)

The design is in `docs/ui-prototype/CAPTrack_UI_Prototype_v2.pdf`. Coordinator = screens 10 to 12 = **PDF pages 11 to 13**. Read the page for each step before building it. All the rules in the "Rules for every screen" section above apply.

## Step 4: Coordinator navigation and routes

1. Add a route group `/coordinator` using the team middleware limited to the Coordinator only. Routes: `/coordinator` (dashboard), `/coordinator/booths` (all booths), `/coordinator/assign` (assign tasks).
2. Sidebar for the Coordinator: Dashboard, Booths, Assign tasks (with an amber badge showing the number of unassigned items). The design also shows a "Members" item; leave it out (see the note in Step 8). After login a Coordinator goes to `/coordinator`.
3. Show me the route list and the files you made. Do not build the pages yet.

## Step 5: Coordinator dashboard (PDF page 11)

One Livewire component, at most four blocks:
- **Pipeline** (heading "Pipeline: number of sponsors at each step"): six tiles with a count and the team that holds it: In negotiation (Corporate); Waiting for Admin (stage Approval, no Admin owner); Getting approvals (stage Approval, has an owner; Admin); Setup planning (Logistics; Provision); Ready (Ready and On campus; show "N completed" as a small caption); Cancelled (Corporate). Add an "Assign tasks" button that links to `/coordinator/assign`.
- **Needs your attention** with a count: (a) each sponsor unclaimed for 2 days or more ("Lumen Print House unclaimed for 2 days / No Admin member has taken it", with an "Assign" link to `/coordinator/assign`), (b) each Logistics or Ready sponsor with no setup crew ("Greenline Bikes has no setup crew / Provision · event day 8 Dec"), (c) each rejected approval ("Nimbus Cloud: O&M rejected, reason ..."), (d) each submitted Student Affairs or O&M application that has waited 4 days or more. Show at most 6 lines and a "See all booths" link.
- **Teams this week:** three rows. Corporate: "N secured this month · N in negotiation". Admin: "N unclaimed · N approvals pending". Provision: "N of M spots chosen · N crew missing". Each ends with a chip "On track" (teal) or "Needs help" (amber); "Needs help" when that team has at least one item in "Needs your attention".
- **Recent activity:** the latest 8 rows of `activity_logs` (who, what, when). An `access_denied` row is shown in red with the text "blocked". This block is how you demonstrate the Proxy and the Singleton logger.

## Step 6: All booths (PDF page 12)

One Livewire component:
- Tabs with counts: All finalized (deal status finalized, not cancelled), Waiting for approval (stage Approval), Approved (stage Logistics, Ready, On campus or Completed), Entering today (stage Ready or On campus). A search box for the sponsor name.
- A table: Booth, Event days, Corporate, Admin, Provision, Overall. The four status cells come from `BoothSummary::corporate/admin/provision/overall`, using an `EloquentSponsorAdapter` and two facts you look up per sponsor: `$claimed` (`adminOwnerAssignment() !== null`) and `$hasCrew` (`crew()->exists()`). Load the relations once (`with(['approvals','eventDays','assignments'])`) so the page does not run a query per row.
- Colour the status cells: teal for Done, Set up, Ready; amber for Unclaimed, No crew, Student Affairs, O&M, Gate pass, Planning, Waiting for Admin; red only for Cancelled. The heading line "Read across a row to see which team is holding a booth up."
- Each row links to `/corporate/sponsors/{sponsor}` (the Coordinator may open it).

## Step 7: Assign tasks (PDF page 13)

One Livewire component:
- **Unassigned work** with a count. One card per item:
  - Each finalized sponsor with no Admin owner: name, "Approvals and gate passes · <event days>", a "Choose Admin member" drop-down (Admin team members only) and an "Assign" button calling `Services::approvals()->assignSponsor()`.
  - Each Logistics or Ready sponsor with no setup crew: name, "Setup crew · <event days>", a "Choose Provision member" drop-down and "Assign" calling `Services::logistics()->addCrewMember()`.
- **Workload bars** ("active sponsors per member"): one row for each Corporate, Admin and Provision member with initials, name, team and a number plus a plain Tailwind bar (width relative to the largest count). Count a member's assignments to sponsors whose stage is not Completed and not Cancelled. Show the Admin and Provision members first, since they are the ones you assign to.
- After an assignment, the card disappears and the bar grows. A refused action shows the red banner.

## Step 8: Check, tidy, finish

1. Run `php artisan test` and show me the result. Everything must be green.
2. Run `vendor/bin/pint` once, then `php artisan test` again.
3. Tell me how to click through the check. I will do it myself:
   - As Corporate, add and finalize a sponsor. Log in as the Coordinator: the Dashboard pipeline shows it under "Waiting for Admin", and Assign tasks lists it.
   - Assign it to an Admin member. Check that the pipeline moves it to "Getting approvals", the Booths table shows the Admin cell as "Student Affairs", and the workload bar for that Admin member grows.
   - Take it to Logistics (as Admin), then assign a Provision crew member from Assign tasks. Check "Planning" appears in the Provision cell.
   - As Corporate, try `/coordinator`: it must redirect, and try an Admin action through the page for an Admin member who does not own a sponsor. Check "Recent activity" on the Coordinator dashboard shows a red blocked line.

A note on the "Members" page: the design notes say it is a simple list to add or deactivate accounts and it is not drawn. It is the first thing to cut. If there is time on Day 7, add `/coordinator/members` as a read-only table of users with their team; do not build account editing.

Suggested commit message when I ask: `Add Coordinator screens`

## Done when

- `php artisan test` is fully green (Days 1 to 5, plus 10 new tests).
- The Coordinator dashboard shows the pipeline counts, the attention list, the three team rows and the recent activity.
- The Booths table shows each team's status for every finalized booth, and a tab filters it.
- The Coordinator can assign an unclaimed sponsor to an Admin member and a crew member to a sponsor, and the workload bars update.
- A blocked attempt appears in "Recent activity" in red.
- Pint has been run and nothing else was changed.

Next is Day 7: polish, demo data, the full test run, and the report. No new features.
