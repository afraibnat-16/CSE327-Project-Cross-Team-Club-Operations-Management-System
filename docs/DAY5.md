# DAY 5: Provision team — setup planning, the arena map and the event-day gate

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
- Design: `docs/ui-prototype/CAPTrack_UI_Prototype_v2.pdf`. Page 1 is the cover; **screen number N is on PDF page N+1**. Corporate = pages 2 to 4 and Admin = pages 5 to 7 (both done), **Provision = pages 8 to 10**, Coordinator = pages 11 to 13, page 14 = design notes.
- Colours: blue = navigation and actions, teal = done or approved, amber = waiting or needs action, red = cancelled only.

### What already exists (Days 1 to 4)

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
| Wiring | `app/Services/Services.php` | `Services::sponsors()` and `Services::approvals()` build everything; screens only call these |
| Proxy (Admin) | `app/Patterns/Proxy/ApprovalService`, `ApprovalServiceProxy`, `AccessGuard` | Claim, assign, submit and decide approvals, log gate passes; `AccessGuard` is the shared team check |
| Stage mover | `app/Services/StageAdvancer` | After any change, recomputes the stage and notifies observers |
| Support | `app/Patterns/Support/Actor` | Who is acting: `Actor::fromUser(auth()->user())` |
| Tables | migrations | `users` (+team, phone), `sponsors`, `representatives`, `approvals`, `assignments`, `notes`, `event_days`, `activity_logs`, `notices` |

Corporate screens exist under `/corporate` and Admin screens under `/admin` (dashboard, sponsor pool, approvals and gate passes), with a shared layout, a sidebar that depends on the team, and one team middleware that takes the allowed teams as parameters (`team:admin,coordinator`).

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

## Goal of Day 5

The Provision team can plan setup for every sponsor that Student Affairs has approved: pick a spot for each event day, name the setup crew, mark each day set up, and, on the event days, record who entered and who left. Marking setup complete can move a sponsor to Ready, and recording arrival and departure moves it to On campus and Completed.

**No new pattern classes today.** Day 5 applies the existing patterns again:

| Pattern | How Day 5 uses it |
| --- | --- |
| Proxy | A third proxy, `LogisticsServiceProxy`, guards the Provision actions with the shared `AccessGuard` |
| Observer | Ready, On campus and Completed each notify the Coordinator (and Corporate at the end) through `MemberNotifier` |
| Facade + Composite + Adapter | After every change `StageAdvancer` asks `StageTracker` whether the stage may move on |
| Singleton | Every action and refusal is written through `ActivityLogger` |

Business rules built in today:
- Setup can only be planned for sponsors in Logistics or Ready (not before Student Affairs approves, not after arrival).
- A day can be marked "set up" only when it has a spot and the sponsor has at least one setup crew member.
- `setup_arranged` becomes true by itself when EVERY event day has a spot and is marked set up. (Nobody ticks it by hand.)
- "Mark entered" needs the sponsor to be Ready or On campus AND that day's entry pass to be issued. "Mark exited" needs the booth to have entered that day AND the exit pass to be issued.
- Several booths may share one spot on a day. The map shows a small "shared" note instead of refusing (this is the open question in the design notes; the default is "allow and warn").
- For testing and demos the screens do NOT check that the event day is today, so you can walk through the whole event before 8 December.

## Step 1: Check the database and add what Day 5 needs

Confirm what exists, add ONLY what is missing, and tell me exactly what you changed.

- `event_days`: needs `setup_done` (boolean, default false). Also confirm `location` (nullable string), `entry_pass`, `exit_pass` (booleans, default false; `true` means the pass is issued, as Day 4 already stores it), `arrived_at`, `left_at` (nullable timestamps).
- `EventDay` model: needs a `sponsor()` belongs-to relationship. Cast `arrived_at` and `left_at` to datetimes, `setup_done` to boolean.
- `Sponsor` model: add this helper (use exactly this):

```php
/** The Provision members who set this sponsor's booth up. */
public function crew()
{
    return $this->assignments()->where('team', 'provision')->where('duty', 'crew');
}
```

- Create the enum `app/Enums/BoothLocation.php` if it does not exist:

```php
<?php
namespace App\Enums;

/** The six places a booth can go in the second-floor arena. */
enum BoothLocation: string
{
    case NacFront  = 'NAC-Front';
    case NacMiddle = 'NAC-Middle';
    case NacBack   = 'NAC-Back';
    case SacFront  = 'SAC-Front';
    case SacMiddle = 'SAC-Middle';
    case SacBack   = 'SAC-Back';

    public function label(): string
    {
        return $this->value;
    }

    /** @return string[] the values for a drop-down list */
    public static function options(): array
    {
        return array_map(fn (self $location) => $location->value, self::cases());
    }
}
```

Then stop.

## Step 2: Provision service and its Proxy

Create these four files.

`app/Patterns/Proxy/LogisticsServiceInterface.php`:

```php
<?php
namespace App\Patterns\Proxy;

use App\Enums\BoothLocation;
use App\Patterns\Support\Actor;

/** What the Provision screens can ask for. The real service and its proxy both offer exactly these. */
interface LogisticsServiceInterface
{
    /** Choose the spot for one event day. */
    public function setLocation(int $eventDayId, BoothLocation $location, Actor $actor): void;

    /** Mark one event day as set up (or not). */
    public function setSetupDone(int $eventDayId, bool $done, Actor $actor): void;

    /** Add a Provision member to a sponsor's setup crew. */
    public function addCrewMember(int $sponsorId, int $userId, Actor $actor): void;

    /** Take a member off a sponsor's setup crew. */
    public function removeCrewMember(int $sponsorId, int $userId, Actor $actor): void;

    /** Record that the booth came in through the gate on this event day. */
    public function markEntered(int $eventDayId, Actor $actor): void;

    /** Record that the booth left on this event day. */
    public function markExited(int $eventDayId, Actor $actor): void;
}
```

`app/Patterns/Proxy/LogisticsService.php`:

```php
<?php
namespace App\Patterns\Proxy;

use App\Enums\BoothLocation;
use App\Enums\Stage;
use App\Enums\Team;
use App\Models\EventDay;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use App\Services\StageAdvancer;
use DomainException;

/**
 * The real service for the Provision team's work. It has no team checks (the
 * proxy does that) but it does check the business rules.
 */
final class LogisticsService implements LogisticsServiceInterface
{
    public function __construct(
        private StageAdvancer $advancer,
        private ActivityLogger $logger,
    ) {}

    public function setLocation(int $eventDayId, BoothLocation $location, Actor $actor): void
    {
        $day = EventDay::with('sponsor')->findOrFail($eventDayId);
        $this->assertPlannable($day->sponsor);

        $day->update(['location' => $location->value]);
        $this->logger->log($day->sponsor_id, $actor->id, 'location_set', $day->event_date . ' at ' . $location->label());

        $this->syncSetup($day->sponsor, $actor);
    }

    public function setSetupDone(int $eventDayId, bool $done, Actor $actor): void
    {
        $day     = EventDay::with('sponsor')->findOrFail($eventDayId);
        $sponsor = $day->sponsor;
        $this->assertPlannable($sponsor);

        if ($done) {
            if ($day->location === null) {
                throw new DomainException('Choose a spot for this day first.');
            }
            if (! $sponsor->crew()->exists()) {
                throw new DomainException('Add at least one setup crew member first.');
            }
        }

        $day->update(['setup_done' => $done]);
        $this->logger->log($sponsor->id, $actor->id, $done ? 'setup_done' : 'setup_undone', (string) $day->event_date);

        $this->syncSetup($sponsor, $actor);
    }

    public function addCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $sponsor = Sponsor::findOrFail($sponsorId);
        $member  = User::findOrFail($userId);
        $this->assertPlannable($sponsor);

        if ($member->team !== Team::Provision) {
            throw new DomainException('Please choose a member of the Provision team.');
        }
        if ($sponsor->crew()->where('user_id', $member->id)->exists()) {
            throw new DomainException($member->name . ' is already on this crew.');
        }

        $assignedByOther = $member->id !== $actor->id;

        $sponsor->assignments()->create([
            'user_id'     => $member->id,
            'team'        => 'provision',
            'duty'        => 'crew',
            'how'         => $assignedByOther ? 'assigned' : 'self',
            'assigned_by' => $assignedByOther ? $actor->id : null,
            'claimed_at'  => now(),
        ]);

        $this->logger->log($sponsorId, $actor->id, 'crew_added', $member->name);
    }

    public function removeCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $sponsor = Sponsor::findOrFail($sponsorId);
        $this->assertPlannable($sponsor);

        $sponsor->crew()->where('user_id', $userId)->delete();
        $this->logger->log($sponsorId, $actor->id, 'crew_removed', 'member ' . $userId);
    }

    public function markEntered(int $eventDayId, Actor $actor): void
    {
        $day     = EventDay::with('sponsor')->findOrFail($eventDayId);
        $sponsor = $day->sponsor;

        if (! in_array($sponsor->stage, [Stage::Ready, Stage::OnCampus], true)) {
            throw new DomainException($sponsor->organization_name . ' is not ready to arrive yet. Its stage is ' . $sponsor->stage->label() . '.');
        }
        if (! $day->entry_pass) {
            throw new DomainException('The entry pass for this day has not been issued.');
        }
        if ($day->arrived_at !== null) {
            throw new DomainException('This booth is already marked as entered for this day.');
        }

        $day->update(['arrived_at' => now()]);
        $this->logger->log($sponsor->id, $actor->id, 'entered', (string) $day->event_date);

        $this->advancer->refresh($sponsor, $actor);
    }

    public function markExited(int $eventDayId, Actor $actor): void
    {
        $day     = EventDay::with('sponsor')->findOrFail($eventDayId);
        $sponsor = $day->sponsor;

        if ($day->arrived_at === null) {
            throw new DomainException('Mark this booth as entered before marking it as exited.');
        }
        if (! $day->exit_pass) {
            throw new DomainException('The exit pass for this day has not been issued.');
        }
        if ($day->left_at !== null) {
            throw new DomainException('This booth is already marked as exited for this day.');
        }

        $day->update(['left_at' => now()]);
        $this->logger->log($sponsor->id, $actor->id, 'exited', (string) $day->event_date);

        $this->advancer->refresh($sponsor, $actor);
    }

    // Setup can be planned from Logistics until the booth arrives.
    private function assertPlannable(Sponsor $sponsor): void
    {
        if (! in_array($sponsor->stage, [Stage::Logistics, Stage::Ready], true)) {
            throw new DomainException('Setup can only be planned after Student Affairs approves and before the booth arrives.');
        }
    }

    // setup_arranged follows the event days: true only when every day has a spot and is set up.
    private function syncSetup(Sponsor $sponsor, Actor $actor): void
    {
        $sponsor->load('eventDays');

        $arranged = $sponsor->eventDays->isNotEmpty()
            && $sponsor->eventDays->every(fn ($day) => $day->location !== null && (bool) $day->setup_done);

        if ($arranged !== (bool) $sponsor->setup_arranged) {
            $sponsor->update(['setup_arranged' => $arranged]);
        }

        $this->advancer->refresh($sponsor, $actor);
    }
}
```

`app/Patterns/Proxy/LogisticsServiceProxy.php`:

```php
<?php
namespace App\Patterns\Proxy;

use App\Enums\BoothLocation;
use App\Enums\Team;
use App\Models\EventDay;
use App\Patterns\Support\Actor;

/**
 * Proxy for the Provision service: checks the member's team, then passes the call on.
 */
final class LogisticsServiceProxy implements LogisticsServiceInterface
{
    // Provision does the work; the Coordinator may step in for any of it.
    private const ALLOWED = [Team::Provision, Team::Coordinator];

    public function __construct(
        private LogisticsServiceInterface $real,
        private AccessGuard $guard,
    ) {}

    public function setLocation(int $eventDayId, BoothLocation $location, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'setLocation', $actor, $this->sponsorOf($eventDayId));
        $this->real->setLocation($eventDayId, $location, $actor);
    }

    public function setSetupDone(int $eventDayId, bool $done, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'setSetupDone', $actor, $this->sponsorOf($eventDayId));
        $this->real->setSetupDone($eventDayId, $done, $actor);
    }

    public function addCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'addCrewMember', $actor, $sponsorId);
        $this->real->addCrewMember($sponsorId, $userId, $actor);
    }

    public function removeCrewMember(int $sponsorId, int $userId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'removeCrewMember', $actor, $sponsorId);
        $this->real->removeCrewMember($sponsorId, $userId, $actor);
    }

    public function markEntered(int $eventDayId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'markEntered', $actor, $this->sponsorOf($eventDayId));
        $this->real->markEntered($eventDayId, $actor);
    }

    public function markExited(int $eventDayId, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'markExited', $actor, $this->sponsorOf($eventDayId));
        $this->real->markExited($eventDayId, $actor);
    }

    // The log entry should name the sponsor, so look it up from the event day.
    private function sponsorOf(int $eventDayId): ?int
    {
        return EventDay::find($eventDayId)?->sponsor_id;
    }
}
```

Open `app/Services/Services.php` and add, next to `approvals()`:

```php
public static function logistics(): LogisticsServiceInterface
{
    $logger    = self::logger();
    $publisher = self::publisher($logger);
    $real      = new LogisticsService(new StageAdvancer(new StageTracker(), $publisher), $logger);

    return new LogisticsServiceProxy($real, new AccessGuard($logger));
}
```

Add the three imports (`LogisticsService`, `LogisticsServiceInterface`, `LogisticsServiceProxy` from `App\Patterns\Proxy`). Change nothing else in that file. Stop.

## Step 3: A shared helper for the tests

Several test files now need "a sponsor that has been walked to a certain point". Put that in one shared trait so it is written once. Create `tests/Concerns/BuildsSponsors.php`:

```php
<?php
namespace Tests\Concerns;

use App\Enums\Office;
use App\Enums\Team;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Builder\SponsorBuilder;
use App\Patterns\Support\Actor;
use App\Services\Services;

/**
 * Test helpers that walk a sponsor through the workflow using the real
 * services, so each test can start from the point it cares about.
 * Use this in a test class that has RefreshDatabase and calls $this->seed().
 */
trait BuildsSponsors
{
    protected function actorFor(string $team): Actor
    {
        $user = User::where('team', $team)->firstOrFail();

        return new Actor($user->id, $user->name, Team::from($team));
    }

    // A finalized sponsor with two event days, waiting in the Approval stage.
    protected function sponsorAtApproval(): int
    {
        $corporate = $this->actorFor('corporate');

        $data = (new SponsorBuilder())->name('Test Co')->contact('Rafi', '01700000000')->amount(50000)->build();
        $data['representative'] = ['name' => 'Rafi', 'phone' => '01700000000'];

        $id = Services::sponsors()->createSponsor($data, $corporate);
        Sponsor::findOrFail($id)->eventDays()->createMany([
            ['event_date' => '2026-12-08'],
            ['event_date' => '2026-12-09'],
        ]);
        Services::sponsors()->finalizeDeal($id, $corporate);

        return $id;
    }

    // Claimed by the Admin member, with Student Affairs approved: now in Logistics.
    protected function sponsorInLogistics(): int
    {
        $id    = $this->sponsorAtApproval();
        $admin = $this->actorFor('admin');

        Services::approvals()->claimSponsor($id, $admin);
        Services::approvals()->submitApproval($id, Office::StudentAffairs, null, $admin);
        Services::approvals()->decideApproval($id, Office::StudentAffairs, true, null, $admin);

        return $id;
    }

    // Everything the Admin team does: O&M approved and every gate pass issued.
    protected function approveEverything(int $id): void
    {
        $admin    = $this->actorFor('admin');
        $approvals = Services::approvals();

        $approvals->submitApproval($id, Office::OpsManagement, null, $admin);
        $approvals->decideApproval($id, Office::OpsManagement, true, null, $admin);

        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $approvals->markGatePass($id, $day->id, 'entry', $admin);
            $approvals->markGatePass($id, $day->id, 'exit', $admin);
        }
    }

    // Everything the Provision team does: a crew member, a spot and "set up" for every day.
    protected function setUpEverything(int $id): void
    {
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();
        $crewId    = $provision->id;

        $logistics->addCrewMember($id, $crewId, $provision);

        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $logistics->setLocation($day->id, \App\Enums\BoothLocation::NacMiddle, $provision);
            $logistics->setSetupDone($day->id, true, $provision);
        }
    }

    // A sponsor that is fully Ready to arrive.
    protected function sponsorReady(): int
    {
        $id = $this->sponsorInLogistics();
        $this->approveEverything($id);
        $this->setUpEverything($id);

        return $id;
    }
}
```

Stop.

## Step 4: Tests

First, make `LogisticsServiceProxy` easy to unit-test. The real proxy looks the sponsor up in the database to name it in the log, which a no-database test cannot do. Edit `LogisticsServiceProxy`: give the constructor an optional third parameter and let `sponsorOf` use it when given:

```php
public function __construct(
    private LogisticsServiceInterface $real,
    private AccessGuard $guard,
    private ?\Closure $sponsorLookup = null,
) {}

// The log entry should name the sponsor, so look it up from the event day.
private function sponsorOf(int $eventDayId): ?int
{
    if ($this->sponsorLookup !== null) {
        return ($this->sponsorLookup)($eventDayId);
    }

    return EventDay::find($eventDayId)?->sponsor_id;
}
```

Then create `tests/Unit/Patterns/PatternsDay5Test.php` (no database):

```php
<?php
namespace Tests\Unit\Patterns;

use App\Enums\BoothLocation;
use App\Enums\Team;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Proxy\AccessGuard;
use App\Patterns\Proxy\LogisticsServiceInterface;
use App\Patterns\Proxy\LogisticsServiceProxy;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use PHPUnit\Framework\TestCase;

/** A stand-in for the real Provision service that remembers which actions were called. */
class FakeLogisticsService implements LogisticsServiceInterface
{
    public array $calls = [];

    public function setLocation(int $eventDayId, BoothLocation $location, Actor $actor): void { $this->calls[] = 'setLocation'; }
    public function setSetupDone(int $eventDayId, bool $done, Actor $actor): void { $this->calls[] = 'setSetupDone'; }
    public function addCrewMember(int $sponsorId, int $userId, Actor $actor): void { $this->calls[] = 'addCrewMember'; }
    public function removeCrewMember(int $sponsorId, int $userId, Actor $actor): void { $this->calls[] = 'removeCrewMember'; }
    public function markEntered(int $eventDayId, Actor $actor): void { $this->calls[] = 'markEntered'; }
    public function markExited(int $eventDayId, Actor $actor): void { $this->calls[] = 'markExited'; }
}

class PatternsDay5Test extends TestCase
{
    private FakeLogisticsService $fake;
    private LogisticsServiceProxy $proxy;

    protected function setUp(): void
    {
        $logger = ActivityLogger::getInstance();
        $logger->clear();
        $logger->setWriter(null);

        $this->fake  = new FakeLogisticsService();
        $this->proxy = new LogisticsServiceProxy($this->fake, new AccessGuard($logger), fn (int $dayId) => 7);
    }

    private function actor(Team $team): Actor
    {
        return new Actor(1, 'Someone', $team);
    }

    public function test_provision_may_plan_and_record_arrivals(): void
    {
        $provision = $this->actor(Team::Provision);

        $this->proxy->setLocation(1, BoothLocation::NacFront, $provision);
        $this->proxy->setSetupDone(1, true, $provision);
        $this->proxy->addCrewMember(7, 3, $provision);
        $this->proxy->markEntered(1, $provision);
        $this->proxy->markExited(1, $provision);

        $this->assertSame(['setLocation', 'setSetupDone', 'addCrewMember', 'markEntered', 'markExited'], $this->fake->calls);
    }

    public function test_the_coordinator_may_step_in(): void
    {
        $this->proxy->addCrewMember(7, 3, $this->actor(Team::Coordinator));

        $this->assertSame(['addCrewMember'], $this->fake->calls);
    }

    public function test_corporate_may_not_plan_setup(): void
    {
        $this->expectException(AccessDenied::class);

        $this->proxy->setLocation(1, BoothLocation::NacFront, $this->actor(Team::Corporate));
    }

    public function test_admin_may_not_record_arrivals(): void
    {
        try {
            $this->proxy->markEntered(1, $this->actor(Team::Admin));
            $this->fail('The proxy should have blocked this.');
        } catch (AccessDenied $e) {
            $this->assertSame([], $this->fake->calls);   // the real service was never reached
        }
    }

    public function test_a_blocked_attempt_names_the_sponsor_in_the_log(): void
    {
        try {
            $this->proxy->markExited(1, $this->actor(Team::Corporate));
        } catch (AccessDenied $e) {
        }

        $entry = ActivityLogger::getInstance()->entries()[0];
        $this->assertSame('access_denied', $entry['action']);
        $this->assertSame(7, $entry['sponsorId']);
    }

    public function test_there_are_six_locations_for_the_drop_down(): void
    {
        $this->assertSame(
            ['NAC-Front', 'NAC-Middle', 'NAC-Back', 'SAC-Front', 'SAC-Middle', 'SAC-Back'],
            BoothLocation::options()
        );
    }
}
```

`tests/Feature/LogisticsServiceTest.php` (database and seeder):

```php
<?php
namespace Tests\Feature;

use App\Enums\BoothLocation;
use App\Enums\Stage;
use App\Models\Sponsor;
use App\Services\Services;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSponsors;
use Tests\TestCase;

class LogisticsServiceTest extends TestCase
{
    use BuildsSponsors;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_setup_cannot_be_planned_before_student_affairs_approves(): void
    {
        $id  = $this->sponsorAtApproval();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $this->expectException(DomainException::class);

        Services::logistics()->setLocation($day->id, BoothLocation::NacFront, $this->actorFor('provision'));
    }

    public function test_a_day_cannot_be_marked_set_up_without_a_spot_and_a_crew(): void
    {
        $id  = $this->sponsorInLogistics();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $this->expectException(DomainException::class);

        Services::logistics()->setSetupDone($day->id, true, $this->actorFor('provision'));
    }

    public function test_only_a_provision_member_can_join_the_crew(): void
    {
        $id = $this->sponsorInLogistics();
        $admin = $this->actorFor('admin');

        $this->expectException(DomainException::class);

        Services::logistics()->addCrewMember($id, $admin->id, $this->actorFor('provision'));
    }

    public function test_setup_arranged_turns_on_only_when_every_day_is_set_up(): void
    {
        $id        = $this->sponsorInLogistics();
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();
        $days      = Sponsor::findOrFail($id)->eventDays;

        $logistics->addCrewMember($id, $provision->id, $provision);
        $logistics->setLocation($days[0]->id, BoothLocation::NacBack, $provision);
        $logistics->setSetupDone($days[0]->id, true, $provision);

        $this->assertFalse((bool) Sponsor::findOrFail($id)->setup_arranged);

        $logistics->setLocation($days[1]->id, BoothLocation::NacBack, $provision);
        $logistics->setSetupDone($days[1]->id, true, $provision);

        $this->assertTrue((bool) Sponsor::findOrFail($id)->setup_arranged);
    }

    public function test_finishing_setup_and_approvals_moves_the_sponsor_to_ready(): void
    {
        $id = $this->sponsorReady();

        $this->assertSame(Stage::Ready, Sponsor::findOrFail($id)->stage);
        $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => 'coordinator']);
    }

    public function test_a_booth_cannot_enter_before_it_is_ready(): void
    {
        $id  = $this->sponsorInLogistics();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $this->expectException(DomainException::class);

        Services::logistics()->markEntered($day->id, $this->actorFor('provision'));
    }

    public function test_entering_moves_the_sponsor_to_on_campus(): void
    {
        $id  = $this->sponsorReady();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        Services::logistics()->markEntered($day->id, $this->actorFor('provision'));

        $this->assertSame(Stage::OnCampus, Sponsor::findOrFail($id)->stage);
        $this->assertNotNull($day->fresh()->arrived_at);
    }

    public function test_a_booth_cannot_exit_before_it_has_entered(): void
    {
        $id  = $this->sponsorReady();
        $day = Sponsor::findOrFail($id)->eventDays()->firstOrFail();

        $this->expectException(DomainException::class);

        Services::logistics()->markExited($day->id, $this->actorFor('provision'));
    }

    public function test_the_sponsor_is_completed_when_every_day_has_entered_and_exited(): void
    {
        $id        = $this->sponsorReady();
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();

        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $logistics->markEntered($day->id, $provision);
            $logistics->markExited($day->id, $provision);
        }

        $this->assertSame(Stage::Completed, Sponsor::findOrFail($id)->stage);
        $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => 'corporate']);
    }
}
```

Run `php artisan test` and show me the full result. Expected: everything from Days 1 to 4 plus 6 + 9 = 15 new tests, all green. If a feature test fails because a name differs (for example `event_date`, the `assignments` columns, or the pass values), fix the name in the real code or migration and tell me what you changed. If anything else fails, show me the error and propose the smallest fix before changing code. Note: `entries()` in the unit test must return the log entries with the key `sponsorId`; if the key differs, adjust the test's key name only.

Suggested commit message when I ask: `Add Provision service, Proxy and tests`

## Part B: Provision screens (Steps 5 to 8)

The design is in `docs/ui-prototype/CAPTrack_UI_Prototype_v2.pdf`. Provision = screens 7 to 9 = **PDF pages 8 to 10**. Read the page for each step before building it. All the rules in the "Rules for every screen" section above apply.

## Step 5: Provision navigation and routes

1. Add a route group `/provision` using the team middleware from Day 4 (`team:provision,coordinator`). Routes: `/provision` (dashboard), `/provision/setup` (setup planning, a list with the selected booth on the right), `/provision/setup/{sponsor}` (the same page with that booth selected), `/provision/event-day` (gate screen).
2. Sidebar for Provision: Dashboard, Setup planning, Event day. After login a Provision member goes to `/provision`.
3. Show me the route list and the files you made. Do not build the pages yet.

## Step 6: Provision dashboard (PDF page 8)

One Livewire component, at most four blocks:
- **Four summary cards.** Booths to plan: sponsors in the Logistics stage, subtitle "Student Affairs approved". Spots chosen: for the first event date that still has booths, "N of M" (event days on that date with a location, out of all event days on that date), subtitle "for <date>". Setup crew missing: Logistics or Ready sponsors with no crew member (`crew()` empty). Setups done: sponsors with `setup_arranged` true.
- **Arena map:** heading "Second-floor arena on <date>" with a small date switcher built from the distinct event dates. Six tiles in two rows of three: NAC-Front, NAC-Middle, NAC-Back, SAC-Front, SAC-Middle, SAC-Back. Each tile shows the booth name in it (teal if set up, amber if not), or "Free" in grey. If two or more booths share a tile, show the first name plus "+1 shared" in amber. **Tapping a tile** opens a small list of that date's booths; choosing one calls `Services::logistics()->setLocation()` for that booth and day. Under the map, the note: "Several booths may share an area if it is large enough; the plan shows one per spot to keep it simple."
- **Needs action card:** one line per sponsor in Logistics or Ready with no crew ("Greenline Bikes has no setup crew", with an "Assign" link to its setup page), one line for each sponsor that needs electricity while O&M is not approved ("Nimbus Cloud needs electricity, O&M approval still pending"), and the unread `notices` for the `provision` team, each with "Mark as read".

## Step 7: Setup planning (PDF page 9)

One Livewire component. Left: a list of booths, right: the selected booth.
- **Left list:** every sponsor that Student Affairs has approved (stage Logistics, Ready, On campus or Completed; never Negotiation, Approval or Cancelled), with a chip: "Not set up" (amber), "No crew" (amber), "Set up" (teal). Title "Booths" with the count.
- **Right panel** for the selected booth: name, event days, "needs electricity" if so.
  - A table, one row per event day: date, a drop-down of `BoothLocation::options()` (calls `setLocation()` when changed), and "Booth set up?" with two buttons Not yet / Done (calls `setSetupDone()`). Show the drop-down and buttons as read-only once the stage is On campus or later.
  - **Setup crew:** the crew members as small avatar chips (initials and name, with a remove "x"), and an "Add member" drop-down of Provision members who are not on the crew yet (calls `addCrewMember()` / `removeCrewMember()`).
  - **What they need from Corporate:** the sponsor's setup needs (one chip per line, such as "1 table, 2 chairs"), plus a chip "1 power socket" with an amber "O&M pending" or teal "O&M approved" status if electricity is needed.
  - Show the stage tracker's `missing` list (through `StageTracker` and `EloquentSponsorAdapter`, as on Day 3) as a short amber list titled "Still needed to be Ready".

## Step 8: Event day (PDF page 10)

A separate, simple page for the gate. It must work on a phone: big buttons, one column on small screens.
- Header "Event day · <weekday date>" and a switcher with the event dates.
- Three summary cards: Booths expected today (event days on that date for sponsors in Ready or On campus), On campus now (arrived and not left), Not arrived yet (names).
- One card per booth: name, spot and "N people" (representatives count), a status chip (Expected = amber, On campus = teal, Left = grey), "Pass issued" lines for Entry and Exit (teal tick or amber dash), entered time, and one button: "Mark entered" (when not entered), "Mark exited" (when entered and not left). Buttons call `markEntered()` / `markExited()`. The service refuses wrongly (pass not issued, not Ready), so just show the message in the red banner. Show the helper line "Mark entered only works when the entry pass is issued; Mark exited needs the exit pass."

## Step 9: Check, tidy, finish

1. Run `php artisan test` and show me the result. Everything must be green.
2. Run `vendor/bin/pint` once, then `php artisan test` again.
3. Tell me how to click through the check. I will do it myself:
   - Use a sponsor that Admin has taken to Logistics (Day 4 click-through). Log in as Provision. It appears in Setup planning with "No crew".
   - Add a crew member, pick a spot for each day, mark each day Done. Check that the sponsor shows "Set up" and that the map tile turns teal.
   - Log in as Admin, approve O&M and issue all gate passes. Check that the sponsor becomes Ready (Corporate tracker) and that the Coordinator has a notice.
   - On the Event day page, mark entered, then exited, for every day. Check that the sponsor reaches Completed.
   - Log in as Corporate and try `/provision`: it must redirect.

Suggested commit message when I ask: `Add Provision screens`

## Done when

- `php artisan test` is fully green (Days 1 to 4, plus 15 new tests).
- A Provision member can pick a spot for each event day, add crew, and mark days set up; `setup_arranged` follows by itself.
- A sponsor with approvals and setup done becomes Ready and the Coordinator gets a notice.
- Mark entered and Mark exited move the sponsor to On campus and then Completed, and are refused when the pass is missing or the order is wrong.
- A non-Provision member who tries a Provision action is refused and the attempt is in `activity_logs`.
- Pint has been run and nothing else was changed.

Do NOT build the Coordinator screens. That is Day 6.
