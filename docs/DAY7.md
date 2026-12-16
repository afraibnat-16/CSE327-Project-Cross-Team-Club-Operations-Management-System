# DAY 7: Polish, demo data, full tests, README, demo script and report

> **Instructions for the AI assistant (Claude Code or any other).** Read `CLAUDE.md` and the "Project context" section below first. Work on ONE step at a time. When a step says "create" or "replace", use exactly the files and contents shown (do not rename, restructure or add features). Add short plain-language comments to everything you write: one comment above each class and each non-obvious method (comments only, never change what the code does). After each step: run `php -l` on every PHP file you touched, tell me what you did in plain words, and STOP. Wait for me to say "next". Do not commit or push unless I ask. Do not touch any file not named in the step, except where a step says to check or fix something specific. **Day 7 adds no features.**
>
> **If a name in this file does not match the real code** (a column, a relationship, a class, a URL), do not guess silently. Fix the name in the code YOU are writing, keep the real code's name, and tell me exactly what differed. The code in this file was written without being able to open the repository, so small naming differences are expected.

## Project context (read this first)

CAPTrack is the CSE327 (Software Engineering, NSU, Fall 2026) project: an internal web app for the NSU ACM Student Chapter's CAP Force (Corporate, Admin, Provision teams plus a Coordinator) to track each sponsor from the first deal conversation to the end of the event (8 to 12 December 2026).

- Stack: Laravel (PHP 8.3, Livewire starter kit), Blade + Tailwind, SQLite locally, PHPUnit, Pint. Repo: https://github.com/afraibnat-16/CSE327-Project-Cross-Team-Club-Operations-Management-System (one laptop, Afra's).
- The instructor requires design patterns to be **hand-written from scratch** in `app/Patterns/`. Do NOT use Laravel Events, Policies, `app()->singleton()` or Laravel Facades for the pattern parts.
- A "member" is a row in the `users` table with a `team` (`corporate`, `admin`, `provision`, `coordinator`; enum `App\Enums\Team`).
- Stages (enum `App\Enums\Stage`): Negotiation, Approval, Logistics, Ready, On campus, Completed, Cancelled. `Stage::owner()` says which team acts in each stage.
- Offices (enum `App\Enums\Office`): `StudentAffairs`, `OpsManagement` (Operations & Management, "O&M"), `GatePass` (Security Office).
- Design: `docs/ui-prototype/CAPTrack_UI_Prototype_v2.pdf`. Page 1 is the cover; **screen number N is on PDF page N+1**. Corporate = pages 2 to 4, Admin = pages 5 to 7, Provision = pages 8 to 10, Coordinator = pages 11 to 13 (all built), page 14 = design notes.
- Colours: blue = navigation and actions, teal = done or approved, amber = waiting or needs action, red = cancelled only.

### What already exists (Days 1 to 6)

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
| Overview | `app/Services/BoothSummary` | The words in the Coordinator's All booths table |
| Test helper | `tests/Concerns/BuildsSponsors` | Walks a sponsor to a chosen point (`sponsorAtApproval`, `sponsorInLogistics`, `sponsorReady`, ...) |
| Support | `app/Patterns/Support/Actor` | Who is acting: `Actor::fromUser(auth()->user())` |
| Tables | migrations | `users` (+team, phone), `sponsors`, `representatives`, `approvals`, `assignments`, `notes`, `event_days`, `activity_logs`, `notices` |

All four teams have screens: `/corporate`, `/admin`, `/provision` and `/coordinator`, with a shared layout, a sidebar that depends on the team, and one team middleware that takes the allowed teams as parameters. The Coordinator may also open every other team's pages.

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

## Goal of Day 7

No new features today. The project already does everything the design shows. Day 7 makes it **safe to demo and easy to hand in**: realistic demo data, tests for the whole life of a sponsor, a clean repository, an updated report, and a rehearsed demo.

If you are behind, the order of importance is: Step 1 (green tests), Step 2 (demo data), Step 4 (demo script), Step 5 (README). The rest can be shortened.

## Step 1: Full check

1. Run `php artisan test`. Show me the whole result. Everything must be green. If a test fails, show me the error and propose the smallest fix before changing code.
2. Run `vendor/bin/pint --test` (it only reports, it changes nothing). If it lists files, run `vendor/bin/pint` once, then `php artisan test` again.
3. Run `git status` and tell me about any file that is not committed or that should not be (for example `.env`, `database/database.sqlite`, `vendor/`, `node_modules/`). Make sure `.gitignore` covers them. Do not commit anything yet.
4. Open `.github/workflows/` and tell me which workflows exist and what each one runs, in plain words. They run on GitHub when we push, so I need to know what could turn red.

Stop.

## Step 2: Demo data

The default seeder (`DatabaseSeeder`) is used by the tests. **Do not change what it creates.** Several tests depend on it (one user per team and at least one sponsor). Create a separate seeder for the demo.

Create `database/seeders/DemoSeeder.php`. It is run with:

```
php artisan migrate:fresh
php artisan db:seed --class=DemoSeeder
```

Rules for this seeder:
- It creates everything itself. It must work on an empty database and must not call `DatabaseSeeder`.
- All logins use the password `password`. Use these members:

| Name | Team | Email |
| --- | --- | --- |
| Rafi Hasan | corporate | rafi@captrack.test |
| Mehjabin Sultana | corporate | mehjabin@captrack.test |
| Tasnim Rahman | admin | tasnim@captrack.test |
| Ayon Das | admin | ayon@captrack.test |
| Imran Kabir | provision | imran@captrack.test |
| Nusrat Jahan | provision | nusrat@captrack.test |
| Sabbir Ahmed | coordinator | sabbir@captrack.test |

- **Make every state change through the services**, with an `Actor` for the member who would really do it: `Services::sponsors()`, `Services::approvals()`, `Services::logistics()`. This keeps the demo data consistent with the rules, produces real `activity_logs` rows and notices, and shows the patterns working. Direct writes to the database are allowed ONLY for backdating (`finalized_at`, `approvals.submitted_on`) so that "unclaimed for 3 days" and "waiting 3 days" show up.
- Every sponsor gets a representative (name and phone) and its event days.
- Dates: use the real event dates, 8 to 12 December 2026. Follow-up dates on notes are relative to today (`now()->addDays(4)` and so on) so they always show up as due soon.

The ten sponsors (made-up names from the design) and the state each must end in:

| Sponsor | Type | Event days | Amount (BDT) | End state, and how to get there |
| --- | --- | --- | --- | --- |
| Kite Coffee | Booth | 10 to 11 Dec | none yet | Negotiation. Two notes; one has a follow-up in 4 days ("Expected to sign the MoU by 28 November") |
| Pixel Forge Studio | Booth | 12 Dec | none yet | Negotiation. One note with a follow-up in 2 days |
| Spark Robotics | Sponsor | 11 to 12 Dec | 35,000 | Finalized, nobody claimed it. Needs electricity; setup needs mention a robot demo. `finalized_at` = 1 day ago |
| Lumen Print House | Booth | 10 Dec | 15,000 | Finalized, nobody claimed it. `finalized_at` = 3 days ago (shows "unclaimed for 2 days or more") |
| Orbit Telecom | Sponsor | 9 Dec | 50,000 | Claimed by Tasnim (self). Student Affairs submitted. Stage Approval |
| Nimbus Cloud Ltd | Booth | 8 to 9 Dec | 30,000 | Assigned to Tasnim by Sabbir. Student Affairs approved; O&M submitted 3 days ago. Needs electricity. Stage Logistics. Crew: Imran. Spot NAC-Middle both days, not set up |
| Brightpath Academy | Booth | 8 to 10 Dec | 40,000 | Claimed by Ayon (self). Everything approved, every gate pass issued. Crew: Nusrat. Spot SAC-Middle all days, set up. Stage Ready |
| DataLeaf Analytics | Booth | 8 Dec | 25,000 | Claimed by Tasnim. Student Affairs and O&M approved; gate passes NOT issued yet. Crew: Imran. Spot NAC-Front, not set up. Stage Logistics |
| Greenline Bikes | Booth | 8 Dec | 20,000 | Claimed by Ayon. Student Affairs and O&M approved, no gate pass yet. **No crew.** Spot NAC-Back. Stage Logistics |
| Arcadia Books | Booth | none | none | Cancelled ("Budget cut on their side" as a note) |

Corporate members create the sponsors (alternate Rafi and Mehjabin, so the workload bars differ). Use `SponsorBuilder` for the data, as the Corporate screen does.

After writing it, run the two commands above, then run `php artisan test` (tests must still be green, because the tests use their own seeding). Show me the counts per stage and tell me any state you could not reach through the services and why. Stop.

## Step 3: Quality sweep

Go through the list below. For each item, tell me whether it is already fine, or fix it with the smallest change. Do not add features.

1. **Registration.** Every member needs a team, so public sign-up must not work. Remove the starter kit's register route and link (or make it show a "ask the coordinator" message). Login, logout and password reset can stay.
2. **Every page, every team.** Log in as each of the seven demo members and open every page in their sidebar. No page may show an error. A page with no data must show a plain "nothing here yet" message, not a blank space.
3. **Errors.** Every service call in a screen is inside a `try`/`catch` for `AccessDenied` and `DomainException` and shows the red banner. Search the Livewire components for service calls that are not.
4. **Wording.** Labels use plain words ("Mark approved", not "Approve status"). Team names are written the same way everywhere ("Student Affairs", "Operations & Management" or "O&M", "Security Office").
5. **Colours.** Red appears only for cancelled and blocked. Teal only means done or approved. Amber means waiting or needs action.
6. **Phone width.** The Event day page must be usable at 375 px width: no sideways scrolling, buttons at least 44 px tall.
7. **Slow queries.** Open the Coordinator "Booths" page and the Admin dashboard with the demo data and check they do not run one query per row (use `with(...)` to load relations). Tell me the query count before and after if you changed anything.
8. **Leftovers.** Remove unused starter-kit pages, routes and files only if they are clearly unused (for example, a demo "Dashboard" view that nothing links to). List what you removed.

Stop after each item that needs a change and tell me what you changed.

## Step 4: Tests for the whole life of a sponsor

Create `tests/Feature/FullLifecycleTest.php`:

```php
<?php
namespace Tests\Feature;

use App\Enums\Stage;
use App\Models\Sponsor;
use App\Services\Services;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSponsors;
use Tests\TestCase;

class FullLifecycleTest extends TestCase
{
    use BuildsSponsors;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_a_sponsor_goes_from_negotiation_to_completed_through_every_team(): void
    {
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();

        // Corporate and Admin and Provision do their parts.
        $id = $this->sponsorReady();
        $this->assertSame(Stage::Ready, Sponsor::findOrFail($id)->stage);

        // Event days: every day enters and leaves.
        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $logistics->markEntered($day->id, $provision);
            $logistics->markExited($day->id, $provision);
        }

        $this->assertSame(Stage::Completed, Sponsor::findOrFail($id)->stage);

        // Every stage change was logged, and each next team was told.
        $this->assertGreaterThanOrEqual(5, \App\Models\ActivityLog::where('sponsor_id', $id)->where('action', 'stage_changed')->count());

        foreach (['admin', 'provision', 'coordinator', 'corporate'] as $team) {
            $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => $team]);
        }
    }

    public function test_a_blocked_attempt_is_recorded_and_changes_nothing(): void
    {
        $id = $this->sponsorAtApproval();

        try {
            Services::approvals()->claimSponsor($id, $this->actorFor('corporate'));
            $this->fail('A Corporate member must not be able to claim a sponsor.');
        } catch (\App\Patterns\Proxy\AccessDenied $e) {
            // expected
        }

        $this->assertNull(Sponsor::findOrFail($id)->adminOwnerAssignment());
        $this->assertDatabaseHas('activity_logs', ['sponsor_id' => $id, 'action' => 'access_denied']);
    }
}
```

Create `tests/Feature/RouteAccessTest.php`:

```php
<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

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
}
```

Run `php artisan test`. Expected: everything from Days 1 to 6 plus 5 new tests (2 lifecycle, 3 route access), all green. If a route test fails because a team's home URL or the login redirect differs, fix the test's URL to the real one and tell me. If a page returns an error for a seeded member, that is a real bug: show me the error and propose the smallest fix.

Suggested commit message when I ask: `Add demo data, lifecycle and access tests`

## Step 5: README

Replace the repository's `README.md` with the text below. Fill the `<...>` parts from the real project, and delete the starter kit's default README text.

````markdown
# CAPTrack — Cross-Team ACM Operations Management System

CSE327 (Software Engineering), North South University, Fall 2026.

CAPTrack tracks every sponsor of the NSU ACM Student Chapter's CAP Force from the first deal conversation to the end of the event (8 to 12 December 2026). Four teams use it: Corporate negotiates the deal, Admin secures the university approvals and gate passes, Provision plans setup and the event-day gate, and the Coordinator watches all three.

## How a sponsor moves

Negotiation, Approval, Logistics, Ready, On campus, Completed (or Cancelled). Each move happens by itself when the checks for the stage pass, and the next team is told.

## Design patterns (hand-written, in `app/Patterns/`)

| Pattern | Where | What it does here |
| --- | --- | --- |
| Singleton | `Singleton/ActivityLogger` | One shared logger for every action |
| Builder | `Builder/SponsorBuilder` | Builds a new sponsor's data step by step |
| Adapter | `Adapter/EloquentSponsorAdapter`, `ArraySponsorData` | One standard way to read a sponsor, from the database or a test array |
| Composite | `Composite/*` | Stage checklists made of single rules and nested groups |
| Factory Method | `Factory/ApprovalFactory` | The right approval object for each office, each with its own submit rule |
| Facade | `Facade/StageTracker` | One call that returns the next stage and what is missing |
| Observer | `Observer/*` | Stage changes are logged and announced to the next team |
| Proxy | `Proxy/*` | Checks the member's team before any action runs (replaces Laravel Policies) |

## Run it

```
git clone <repo url>
cd <folder>
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh
php artisan db:seed --class=DemoSeeder
composer run dev
```

Open the address shown. Demo logins (password `password` for all):

| Team | Email |
| --- | --- |
| Corporate | rafi@captrack.test |
| Admin | tasnim@captrack.test |
| Provision | imran@captrack.test |
| Coordinator | sabbir@captrack.test |

## Test it

```
php artisan test
```

## Team

<Afra Ibnat (ID), Mohammad Nabil Ferdous (ID)>
````

Replace the `composer run dev` line with the command the project actually uses if it differs. Stop.

## Step 6: Demo script (for the presentation)

Create `docs/DEMO.md` with a script of about 8 minutes. Write it as numbered steps; each step has "Click" (what to do), "Say" (one or two plain sentences) and "Pattern" (which pattern the audience is seeing, if any). Use this order, with the demo data from Step 2:

1. **Coordinator dashboard** (Sabbir). Say what the project is for. Show the pipeline and "Needs your attention".
2. **Corporate** (Rafi). Add a new sponsor with an amount, a representative and two event days. Pattern: Builder. Add a note with a follow-up date, then mark it Finalized. Say that the form is not the one moving the stage; a rule is.
3. **Back to the Coordinator.** The sponsor is now "Waiting for Admin". Assign it to Tasnim. Pattern: Proxy (only the Coordinator may assign).
4. **Admin** (Tasnim). Mark Student Affairs submitted, then approved. Show the O&M panel unlocking and the gate pass panel still locked. Patterns: Factory Method (each approval knows when it may be submitted), Observer (Provision was told).
5. **Blocked attempt.** As Corporate, try an Admin action, or as Admin, try to finalize a deal. Show the red message and then the "Recent activity" line on the Coordinator dashboard. Patterns: Proxy, Singleton.
6. **Provision** (Imran). Open Setup planning for the new sponsor: add crew, pick a spot for each day on the arena map, mark each day Done. Show "Still needed to be Ready". Patterns: Facade, Composite.
7. **Admin again.** Approve O&M and issue the gate passes. The sponsor becomes Ready and the Coordinator gets a notice. Pattern: Observer.
8. **Event day** (on a phone-sized window). Mark entered, then try Mark exited on the wrong day to show the refusal, then mark exited properly. The sponsor reaches Completed.
9. **Tests.** Show `php artisan test` running green. Say that the logic of every pattern has unit tests that run without a database, and that the Adapter is what makes that possible.

Add a last section "If something goes wrong" with three lines: how to reset the demo data (`php artisan migrate:fresh` then the seeder), which login to use for each step, and the order of the steps in case the audience asks to skip ahead.

Stop.

## Step 7: Report and diagrams

The course report was written before the code. List for me (do not edit the report yet) every place where the report no longer matches the project. At least check:

1. **Language.** The class diagram and text mention "CAP Core (C++)". The project is PHP on Laravel. State this correctly everywhere; the instructor only required that the pattern code be hand-written from scratch, not a particular language.
2. **Stage rules.** The report says a sponsor becomes Ready when both approvals are approved. The built rules are: Logistics starts when Student Affairs approves, and Ready needs setup arranged, O&M approved and gate passes.
3. **Entities.** The report shows two approvals; the project has three (Student Affairs, O&M, gate passes). The report has no `notes`, `notices` or `deal_status`; the project has all three. `Assignment` gained `how` and `assigned_by`.
4. **Patterns.** The class diagram shows a Facade with an observer list. In the code the Facade (`StageTracker`) has no observers; the Observer pattern is separate (`StageChangePublisher`). Also add Singleton, Builder, Adapter, Composite, Factory Method and Proxy with the real class names (the table in the README).
5. **Functional requirements.** Add the ones the design introduced: claim a sponsor, assign a sponsor, notes with follow-up dates, setup planning, event-day entry and exit, workload view.

Give me the list as a table: report section, what it says, what is true now. Then stop. I will decide what to change.

## Step 8: Finish

1. Run `php artisan test` and `vendor/bin/pint --test` one last time and show me both results.
2. Show me `git status` and a suggested commit list. I will do the commits myself.
3. Remind me of the last things to do by hand: push to GitHub and check that the Actions run is green; check that the README renders; put the repository link in the report; do one full run of `docs/DEMO.md` on a fresh `migrate:fresh` with the demo seeder.

Suggested commit message when I ask: `Add README, demo script and final polish`

## Done when

- `php artisan test` is fully green (Days 1 to 6, plus 5 new tests) and `vendor/bin/pint --test` reports nothing.
- `migrate:fresh` followed by `DemoSeeder` gives a populated app with ten sponsors across all stages, and every demo login works.
- Public registration is gone; every team can open every page in its sidebar without an error.
- `README.md` and `docs/DEMO.md` exist and the demo has been rehearsed once end to end.
- The list of report differences exists and has been decided on.
- The GitHub Actions run on the final push is green.

## If time runs out: what to cut, in this order

1. The monthly bar chart on the Corporate dashboard.
2. The phone-width polish for pages other than Event day.
3. The Coordinator "Recent activity" block (but keep the activity log itself, it is what the Proxy and Singleton demo shows).
4. The arena map tap-to-change (keep the drop-down on the Setup planning page).
5. The workload bars.

Never cut: the stage rules, the Proxy checks, the tests, the README, the demo script.

## Decisions I made that the team may want to change

- Gate passes are locked until O&M approves, and the gate-pass approval turns approved by itself when every event day has both passes.
- Provision starts after Student Affairs approves; electricity shows a warning until O&M approves.
- Several booths may share one spot; the map warns instead of refusing.
- The event-day buttons do not check today's date, so the demo can run before 8 December.
- A Coordinator can open every team's pages and can do every team's actions except self-claiming a sponsor.
