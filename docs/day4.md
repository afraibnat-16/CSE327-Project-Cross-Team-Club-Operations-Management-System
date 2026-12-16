# DAY 4: Admin team — claiming sponsors, approvals and gate passes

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
- Design: `docs/ui-prototype/CAPTrack_UI_Prototype_v2.pdf`. Page 1 is the cover; **screen number N is on PDF page N+1**. Corporate = pages 2 to 4 (done on Day 3), **Admin = pages 5 to 7**, Provision = pages 8 to 10, Coordinator = pages 11 to 13, page 14 = design notes.
- Colours: blue = navigation and actions, teal = done or approved, amber = waiting or needs action, red = cancelled only.

### What already exists (Days 1 to 3)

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
| Wiring | `app/Services/Services.php` | `Services::sponsors()` builds everything; screens only call this |
| Support | `app/Patterns/Support/Actor` | Who is acting: `Actor::fromUser(auth()->user())` |
| Tables | migrations | `users` (+team, phone), `sponsors`, `representatives`, `approvals`, `assignments`, `notes`, `event_days`, `activity_logs`, `notices` |

Corporate screens exist under `/corporate` (dashboard, tracker, sponsor form with notes) with a shared layout, a sidebar that depends on the team, and a middleware that limits `/corporate` to Corporate and Coordinator.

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

## Goal of Day 4

The Admin team can claim a finalized sponsor (or the Coordinator assigns one), submit and record Student Affairs and O&M approvals, and log entry and exit gate passes per event day. Doing these things moves the sponsor through the stages automatically, tells the next team, and is blocked for the wrong team.

**No new pattern classes are added today.** Day 4 applies the existing patterns in a real workflow, and that is worth saying in the report:

| Pattern | How Day 4 uses it |
| --- | --- |
| Factory Method | `ApprovalFactory::make($office)->canSubmit(...)` decides whether an application may be submitted |
| Proxy | A second proxy (`ApprovalServiceProxy`) guards the Admin actions |
| Observer | Approving Student Affairs changes the stage, so the publisher logs it and notifies Provision |
| Facade + Adapter | The stage is recomputed through `StageTracker` and `EloquentSponsorAdapter` after every change |
| Singleton | Every action and every blocked attempt is written through `ActivityLogger` |

## Step 1: Check the database and add what Day 4 needs

Open the migrations, models and seeder. Confirm what exists, add ONLY what is missing, and tell me exactly what you changed.

Expected existing columns (names may differ slightly; report differences):
- `sponsors`: `organization_name`, `type`, `contact_name`, `contact_phone`, `contact_email`, `agreed_amount`, `items`, `setup_needs`, `requires_electricity`, `setup_arranged`, `stage`, `deal_status`.
- `approvals`: `sponsor_id`, `office` (values `student_affairs`, `ops_management`, `security_gate_pass`), `status` (`pending`, `submitted`, `approved`, `rejected`), `submitted_on`.
- `assignments`: `sponsor_id`, `user_id`, `team`, `duty`.
- `event_days`: `sponsor_id`, `event_date`, `location`, `entry_pass`, `exit_pass`, `arrived_at`, `left_at`. Pass columns hold `pending` or `issued`.
- `notices`: `team`, `sponsor_id`, `message`, `read_at`.

Add with ONE new migration (only the columns that are missing):
- `sponsors.finalized_at` (nullable timestamp).
- `approvals.reference` (nullable string), `approvals.remarks` (nullable text), `approvals.decided_on` (nullable date).
- `assignments.how` (nullable string: `self` or `assigned`), `assignments.claimed_at` (nullable timestamp), `assignments.assigned_by` (nullable foreign id to `users`).

Models:
- `Sponsor` must have relationships `approvals()`, `representatives()`, `eventDays()`, `assignments()`, `notes()`.
- Add to `Sponsor` this helper (use exactly this):

```php
/** The Admin member who owns this sponsor's approvals, or null if nobody has claimed it. */
public function adminOwnerAssignment(): ?Assignment
{
    return $this->assignments()->where('team', 'admin')->where('duty', 'owner')->first();
}
```

Add `use App\Models\Assignment;` if needed. Make `finalized_at`, `claimed_at` and `decided_on` castable as dates in their models. Then stop.

## Step 2: Share the "move the stage" logic

Day 3's `SponsorService` has a private loop that recomputes the stage after every change. Admin, Provision and Coordinator services need the same loop, so move it into one class instead of copying it.

Create `app/Services/StageAdvancer.php`:

```php
<?php
namespace App\Services;

use App\Models\Sponsor;
use App\Patterns\Adapter\EloquentSponsorAdapter;
use App\Patterns\Facade\StageTracker;
use App\Patterns\Observer\StageChange;
use App\Patterns\Observer\StageChangePublisher;
use App\Patterns\Support\Actor;

/**
 * Recomputes a sponsor's stage after any change. If the checks now allow the
 * next stage it moves there, tells the observers, and checks again, so a
 * sponsor can move through several stages in one go.
 */
final class StageAdvancer
{
    public function __construct(
        private StageTracker $tracker,
        private StageChangePublisher $publisher,
    ) {}

    public function refresh(Sponsor $sponsor, Actor $actor): void
    {
        do {
            $sponsor->load(['approvals', 'representatives', 'eventDays']);

            $from = $sponsor->stage;
            $to   = $this->tracker->stageAfterChecks(new EloquentSponsorAdapter($sponsor));

            if ($to === $from) {
                return;
            }

            $sponsor->update(['stage' => $to]);

            // Tell every observer: the log, and the notices for the next team.
            $this->publisher->notify(
                new StageChange($sponsor->id, $sponsor->organization_name, $from, $to, $actor)
            );
        } while (true);
    }
}
```

Now edit `app/Patterns/Proxy/SponsorService.php` (small changes only):
1. Constructor becomes `__construct(private StageAdvancer $advancer, private StageChangePublisher $publisher, private ActivityLogger $logger)`. Remove the `StageTracker` and `EloquentSponsorAdapter` imports and add `use App\Services\StageAdvancer;`.
2. Delete the private method `refreshStage`. Replace every `$this->refreshStage($sponsor, $actor)` with `$this->advancer->refresh($sponsor, $actor)`.
3. In `finalizeDeal`, change the update to `['deal_status' => 'finalized', 'finalized_at' => now()]`.

The behaviour must stay identical. Do NOT edit `Services.php` in this step (Step 4 replaces it, so the app is briefly inconsistent; do not run the tests yet). Stop.

## Step 3: Admin service

Create these three files.

`app/Patterns/Proxy/AccessGuard.php`:

```php
<?php
namespace App\Patterns\Proxy;

use App\Enums\Team;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;

/**
 * The permission check shared by every proxy: is this member's team on the
 * allowed list? If not, write the attempt to the log and stop.
 */
final class AccessGuard
{
    public function __construct(private ActivityLogger $logger) {}

    /** @param Team[] $allowed the teams that may do this action */
    public function check(array $allowed, string $action, Actor $actor, ?int $sponsorId = null): void
    {
        if (in_array($actor->team, $allowed, true)) {
            return;
        }

        $this->logger->log($sponsorId, $actor->id, 'access_denied', $actor->team->value . ' tried: ' . $action);

        throw new AccessDenied('The ' . $actor->team->value . ' team cannot do this.');
    }
}
```

`app/Patterns/Proxy/ApprovalServiceInterface.php`:

```php
<?php
namespace App\Patterns\Proxy;

use App\Enums\Office;
use App\Patterns\Support\Actor;

/** What the Admin screens can ask for. The real service and its proxy both offer exactly these. */
interface ApprovalServiceInterface
{
    /** An Admin member takes responsibility for a finalized sponsor. */
    public function claimSponsor(int $sponsorId, Actor $actor): void;

    /** The Coordinator gives a sponsor to a chosen Admin member. */
    public function assignSponsor(int $sponsorId, int $adminUserId, Actor $actor): void;

    /** Log that an application was sent to Student Affairs or O&M. */
    public function submitApproval(int $sponsorId, Office $office, ?string $reference, Actor $actor): void;

    /** Log the office's answer: approved, or rejected with a reason. */
    public function decideApproval(int $sponsorId, Office $office, bool $approved, ?string $remarks, Actor $actor): void;

    /** Log one gate pass as issued. $kind is 'entry' or 'exit'. */
    public function markGatePass(int $sponsorId, int $eventDayId, string $kind, Actor $actor): void;
}
```

`app/Patterns/Proxy/ApprovalService.php`:

```php
<?php
namespace App\Patterns\Proxy;

use App\Enums\Office;
use App\Enums\Team;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Adapter\EloquentSponsorAdapter;
use App\Patterns\Factory\ApprovalFactory;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use App\Services\StageAdvancer;
use Closure;
use DomainException;
use InvalidArgumentException;

/**
 * The real service for the Admin team's work. It has no team checks, because
 * the proxy in front of it does that. It does check the business rules.
 */
final class ApprovalService implements ApprovalServiceInterface
{
    /** @param Closure $tell function (string $team, int $sponsorId, string $message): void that saves a notice */
    public function __construct(
        private StageAdvancer $advancer,
        private ActivityLogger $logger,
        private Closure $tell,
    ) {}

    public function claimSponsor(int $sponsorId, Actor $actor): void
    {
        $sponsor = Sponsor::findOrFail($sponsorId);

        if ($sponsor->deal_status !== 'finalized') {
            throw new DomainException('Only a finalized sponsor can be claimed.');
        }
        if ($sponsor->adminOwnerAssignment() !== null) {
            throw new DomainException('This sponsor already has an Admin owner.');
        }

        $sponsor->assignments()->create([
            'user_id'    => $actor->id,
            'team'       => 'admin',
            'duty'       => 'owner',
            'how'        => 'self',
            'claimed_at' => now(),
        ]);

        $this->logger->log($sponsorId, $actor->id, 'sponsor_claimed', $sponsor->organization_name);
    }

    public function assignSponsor(int $sponsorId, int $adminUserId, Actor $actor): void
    {
        $sponsor = Sponsor::findOrFail($sponsorId);
        $member  = User::findOrFail($adminUserId);

        if ($sponsor->deal_status !== 'finalized') {
            throw new DomainException('Only a finalized sponsor can be assigned.');
        }
        if ($member->team !== Team::Admin) {
            throw new DomainException('Please choose a member of the Admin team.');
        }

        // The Coordinator may also move a sponsor from one Admin member to another.
        $sponsor->assignments()->where('team', 'admin')->where('duty', 'owner')->delete();
        $sponsor->assignments()->create([
            'user_id'     => $member->id,
            'team'        => 'admin',
            'duty'        => 'owner',
            'how'         => 'assigned',
            'assigned_by' => $actor->id,
            'claimed_at'  => now(),
        ]);

        ($this->tell)('admin', $sponsorId, $sponsor->organization_name . ' was assigned to ' . $member->name . '.');
        $this->logger->log($sponsorId, $actor->id, 'sponsor_assigned', $member->name);
    }

    public function submitApproval(int $sponsorId, Office $office, ?string $reference, Actor $actor): void
    {
        if ($office === Office::GatePass) {
            throw new DomainException('Gate passes are logged one event day at a time.');
        }

        $sponsor  = $this->loadOwned($sponsorId, $actor);
        $approval = $this->approvalFor($sponsor, $office);

        if (! in_array($approval->status, ['pending', 'rejected'], true)) {
            throw new DomainException('This application is already ' . $approval->status . '.');
        }

        // Factory Method: the right approval object knows when it may be submitted.
        $request = ApprovalFactory::make($office);

        if (! $request->canSubmit(new EloquentSponsorAdapter($sponsor))) {
            throw new DomainException($request->label() . ' cannot be submitted yet. Finish the step before it first.');
        }

        $approval->update([
            'status'       => 'submitted',
            'submitted_on' => now()->toDateString(),
            'reference'    => $reference,
            'remarks'      => null,
            'decided_on'   => null,
        ]);

        $this->logger->log($sponsorId, $actor->id, 'approval_submitted', $request->label());
    }

    public function decideApproval(int $sponsorId, Office $office, bool $approved, ?string $remarks, Actor $actor): void
    {
        if ($office === Office::GatePass) {
            throw new DomainException('Gate passes are logged one event day at a time.');
        }

        $sponsor  = $this->loadOwned($sponsorId, $actor);
        $approval = $this->approvalFor($sponsor, $office);

        if ($approval->status !== 'submitted') {
            throw new DomainException('Submit the application before recording the reply.');
        }

        $label = ApprovalFactory::make($office)->label();

        $approval->update([
            'status'     => $approved ? 'approved' : 'rejected',
            'decided_on' => now()->toDateString(),
            'remarks'    => $remarks,
        ]);

        $this->logger->log($sponsorId, $actor->id, $approved ? 'approval_approved' : 'approval_rejected', $label);

        if (! $approved) {
            $message = $sponsor->organization_name . ': ' . $label . ' rejected the application.'
                . ($remarks ? ' Reason: ' . $remarks : '');
            ($this->tell)('corporate', $sponsorId, $message);
            ($this->tell)('coordinator', $sponsorId, $message);

            return;
        }

        if ($office === Office::OpsManagement) {
            ($this->tell)('provision', $sponsorId, $sponsor->organization_name . ': O&M approved, electricity and special items can go ahead.');
        }

        $this->advancer->refresh($sponsor, $actor);
    }

    public function markGatePass(int $sponsorId, int $eventDayId, string $kind, Actor $actor): void
    {
        if (! in_array($kind, ['entry', 'exit'], true)) {
            throw new InvalidArgumentException("A gate pass is either 'entry' or 'exit'.");
        }

        $sponsor = $this->loadOwned($sponsorId, $actor);

        // Factory Method again: gate passes stay locked until O&M approves.
        $request = ApprovalFactory::make(Office::GatePass);

        if (! $request->canSubmit(new EloquentSponsorAdapter($sponsor))) {
            throw new DomainException('Gate passes unlock after Operations & Management approves.');
        }

        $day = $sponsor->eventDays->firstWhere('id', $eventDayId);

        if ($day === null) {
            throw new DomainException('That event day does not belong to this sponsor.');
        }

        $day->update([$kind . '_pass' => 'issued']);
        $this->logger->log($sponsorId, $actor->id, 'gate_pass_issued', $kind . ' pass for ' . $day->event_date);

        // When every day has both passes, the gate-pass approval is complete.
        $sponsor->load('eventDays');
        $allIssued = $sponsor->eventDays->isNotEmpty()
            && $sponsor->eventDays->every(fn ($d) => $d->entry_pass === 'issued' && $d->exit_pass === 'issued');

        if ($allIssued) {
            $approval = $this->approvalFor($sponsor, Office::GatePass);
            $approval->update([
                'status'       => 'approved',
                'submitted_on' => $approval->submitted_on ?? now()->toDateString(),
                'decided_on'   => now()->toDateString(),
            ]);
            $this->advancer->refresh($sponsor, $actor);
        }
    }

    // The Coordinator may act on any sponsor; an Admin member only on sponsors they own.
    private function loadOwned(int $sponsorId, Actor $actor): Sponsor
    {
        $sponsor = Sponsor::with(['approvals', 'representatives', 'eventDays'])->findOrFail($sponsorId);

        if ($actor->team === Team::Coordinator) {
            return $sponsor;
        }

        $owner = $sponsor->adminOwnerAssignment();

        if ($owner === null || (int) $owner->user_id !== $actor->id) {
            throw new DomainException('Claim this sponsor first. Only its Admin owner can do this.');
        }

        return $sponsor;
    }

    private function approvalFor(Sponsor $sponsor, Office $office)
    {
        $approval = $sponsor->approvals->firstWhere('office', $office->value);

        if ($approval === null) {
            throw new DomainException('This sponsor has no ' . $office->label() . ' record.');
        }

        return $approval;
    }
}
```

Notes: `$member->team` must compare equal to `Team::Admin`. If `User::team` is not cast to the `Team` enum, fix the cast in the `User` model (this is also what `Actor::fromUser` relies on). Stop after creating these files.

## Step 4: Proxy for the Admin service, and wiring

Create `app/Patterns/Proxy/ApprovalServiceProxy.php`:

```php
<?php
namespace App\Patterns\Proxy;

use App\Enums\Office;
use App\Enums\Team;
use App\Patterns\Support\Actor;

/**
 * Proxy for the Admin service: checks the member's team, then passes the call on.
 */
final class ApprovalServiceProxy implements ApprovalServiceInterface
{
    // Which teams may do each action.
    private const RULES = [
        'claimSponsor'    => [Team::Admin],
        'assignSponsor'   => [Team::Coordinator],
        'submitApproval'  => [Team::Admin, Team::Coordinator],
        'decideApproval'  => [Team::Admin, Team::Coordinator],
        'markGatePass'    => [Team::Admin, Team::Coordinator],
    ];

    public function __construct(
        private ApprovalServiceInterface $real,
        private AccessGuard $guard,
    ) {}

    public function claimSponsor(int $sponsorId, Actor $actor): void
    {
        $this->guard->check(self::RULES['claimSponsor'], 'claimSponsor', $actor, $sponsorId);
        $this->real->claimSponsor($sponsorId, $actor);
    }

    public function assignSponsor(int $sponsorId, int $adminUserId, Actor $actor): void
    {
        $this->guard->check(self::RULES['assignSponsor'], 'assignSponsor', $actor, $sponsorId);
        $this->real->assignSponsor($sponsorId, $adminUserId, $actor);
    }

    public function submitApproval(int $sponsorId, Office $office, ?string $reference, Actor $actor): void
    {
        $this->guard->check(self::RULES['submitApproval'], 'submitApproval', $actor, $sponsorId);
        $this->real->submitApproval($sponsorId, $office, $reference, $actor);
    }

    public function decideApproval(int $sponsorId, Office $office, bool $approved, ?string $remarks, Actor $actor): void
    {
        $this->guard->check(self::RULES['decideApproval'], 'decideApproval', $actor, $sponsorId);
        $this->real->decideApproval($sponsorId, $office, $approved, $remarks, $actor);
    }

    public function markGatePass(int $sponsorId, int $eventDayId, string $kind, Actor $actor): void
    {
        $this->guard->check(self::RULES['markGatePass'], 'markGatePass', $actor, $sponsorId);
        $this->real->markGatePass($sponsorId, $eventDayId, $kind, $actor);
    }
}
```

Replace `app/Services/Services.php` with this (it keeps `sponsors()` and adds `approvals()`; later days add more methods to this same file):

```php
<?php
namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Notice;
use App\Patterns\Facade\StageTracker;
use App\Patterns\Observer\ActivityLogObserver;
use App\Patterns\Observer\MemberNotifier;
use App\Patterns\Observer\StageChangePublisher;
use App\Patterns\Proxy\AccessGuard;
use App\Patterns\Proxy\ApprovalService;
use App\Patterns\Proxy\ApprovalServiceInterface;
use App\Patterns\Proxy\ApprovalServiceProxy;
use App\Patterns\Proxy\SponsorService;
use App\Patterns\Proxy\SponsorServiceInterface;
use App\Patterns\Proxy\SponsorServiceProxy;
use App\Patterns\Singleton\ActivityLogger;
use Closure;

/**
 * The one place that connects all the pieces. Screens call
 * Services::sponsors(), Services::approvals() and so on, and never build the
 * pieces themselves. Every service returned is wrapped in its Proxy.
 */
final class Services
{
    public static function sponsors(): SponsorServiceInterface
    {
        $logger    = self::logger();
        $publisher = self::publisher($logger);
        $real      = new SponsorService(new StageAdvancer(new StageTracker(), $publisher), $publisher, $logger);

        return new SponsorServiceProxy($real, $logger);
    }

    public static function approvals(): ApprovalServiceInterface
    {
        $logger    = self::logger();
        $publisher = self::publisher($logger);
        $real      = new ApprovalService(new StageAdvancer(new StageTracker(), $publisher), $logger, self::teller());

        return new ApprovalServiceProxy($real, new AccessGuard($logger));
    }

    // The Singleton logger, set to save each entry to the activity_logs table.
    private static function logger(): ActivityLogger
    {
        $logger = ActivityLogger::getInstance();
        $logger->setWriter(fn (array $e) => ActivityLog::create([
            'sponsor_id' => $e['sponsorId'],
            'user_id'    => $e['userId'],
            'action'     => $e['action'],
            'details'    => $e['details'],
        ]));

        return $logger;
    }

    // The Observer publisher with its two observers.
    private static function publisher(ActivityLogger $logger): StageChangePublisher
    {
        $publisher = new StageChangePublisher();
        $publisher->attach(new ActivityLogObserver($logger));
        $publisher->attach(new MemberNotifier(self::teller()));

        return $publisher;
    }

    // A small function that saves one notice for a team.
    private static function teller(): Closure
    {
        return fn (string $team, int $sponsorId, string $message) => Notice::create([
            'team'       => $team,
            'sponsor_id' => $sponsorId,
            'message'    => $message,
        ]);
    }
}
```

Run `php artisan test` now. Everything from Days 1 to 3 (including the 4 Day 3 feature tests) must still pass, because the refactor must not change behaviour. If something fails, show me the error and propose the smallest fix. Stop.

## Step 5: Tests

`tests/Unit/Patterns/PatternsDay4Test.php` (no database):

```php
<?php
namespace Tests\Unit\Patterns;

use App\Enums\Office;
use App\Enums\Team;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Proxy\AccessGuard;
use App\Patterns\Proxy\ApprovalServiceInterface;
use App\Patterns\Proxy\ApprovalServiceProxy;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;
use PHPUnit\Framework\TestCase;

/** A stand-in for the real Admin service that remembers which actions were called. */
class FakeApprovalService implements ApprovalServiceInterface
{
    public array $calls = [];

    public function claimSponsor(int $sponsorId, Actor $actor): void { $this->calls[] = 'claimSponsor'; }
    public function assignSponsor(int $sponsorId, int $adminUserId, Actor $actor): void { $this->calls[] = 'assignSponsor'; }
    public function submitApproval(int $sponsorId, Office $office, ?string $reference, Actor $actor): void { $this->calls[] = 'submitApproval'; }
    public function decideApproval(int $sponsorId, Office $office, bool $approved, ?string $remarks, Actor $actor): void { $this->calls[] = 'decideApproval'; }
    public function markGatePass(int $sponsorId, int $eventDayId, string $kind, Actor $actor): void { $this->calls[] = 'markGatePass'; }
}

class PatternsDay4Test extends TestCase
{
    private FakeApprovalService $fake;
    private ApprovalServiceProxy $proxy;

    protected function setUp(): void
    {
        $logger = ActivityLogger::getInstance();
        $logger->clear();
        $logger->setWriter(null);

        $this->fake  = new FakeApprovalService();
        $this->proxy = new ApprovalServiceProxy($this->fake, new AccessGuard($logger));
    }

    private function actor(Team $team): Actor
    {
        return new Actor(1, 'Someone', $team);
    }

    public function test_admin_may_claim_a_sponsor(): void
    {
        $this->proxy->claimSponsor(7, $this->actor(Team::Admin));

        $this->assertSame(['claimSponsor'], $this->fake->calls);
    }

    public function test_corporate_may_not_claim_a_sponsor(): void
    {
        $this->expectException(AccessDenied::class);

        try {
            $this->proxy->claimSponsor(7, $this->actor(Team::Corporate));
        } finally {
            $this->assertSame([], $this->fake->calls);   // the real service was never reached
        }
    }

    public function test_only_the_coordinator_may_assign_a_sponsor(): void
    {
        $this->proxy->assignSponsor(7, 3, $this->actor(Team::Coordinator));
        $this->assertSame(['assignSponsor'], $this->fake->calls);

        $this->expectException(AccessDenied::class);
        $this->proxy->assignSponsor(7, 3, $this->actor(Team::Admin));
    }

    public function test_the_coordinator_may_not_self_claim(): void
    {
        $this->expectException(AccessDenied::class);

        $this->proxy->claimSponsor(7, $this->actor(Team::Coordinator));
    }

    public function test_provision_may_not_record_an_approval(): void
    {
        $this->expectException(AccessDenied::class);

        $this->proxy->decideApproval(7, Office::StudentAffairs, true, null, $this->actor(Team::Provision));
    }

    public function test_admin_may_submit_decide_and_mark_gate_passes(): void
    {
        $admin = $this->actor(Team::Admin);

        $this->proxy->submitApproval(7, Office::StudentAffairs, 'SA-1', $admin);
        $this->proxy->decideApproval(7, Office::StudentAffairs, true, null, $admin);
        $this->proxy->markGatePass(7, 1, 'entry', $admin);

        $this->assertSame(['submitApproval', 'decideApproval', 'markGatePass'], $this->fake->calls);
    }

    public function test_a_blocked_attempt_is_written_to_the_log(): void
    {
        try {
            $this->proxy->markGatePass(7, 1, 'entry', $this->actor(Team::Corporate));
        } catch (AccessDenied $e) {
        }

        $this->assertSame('access_denied', ActivityLogger::getInstance()->entries()[0]['action']);
    }
}
```

`tests/Feature/ApprovalServiceTest.php` (database and seeder):

```php
<?php
namespace Tests\Feature;

use App\Enums\Office;
use App\Enums\Stage;
use App\Enums\Team;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Builder\SponsorBuilder;
use App\Patterns\Support\Actor;
use App\Services\Services;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalServiceTest extends TestCase
{
    use RefreshDatabase;

    private Actor $corporate;
    private Actor $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->corporate = $this->actorFor('corporate');
        $this->admin     = $this->actorFor('admin');
    }

    private function actorFor(string $team): Actor
    {
        $user = User::where('team', $team)->firstOrFail();

        return new Actor($user->id, $user->name, Team::from($team));
    }

    // A new sponsor with two event days, already finalized (so it is in the Approval stage).
    private function sponsorAtApproval(): int
    {
        $data = (new SponsorBuilder())->name('Test Co')->contact('Rafi', '01700000000')->amount(50000)->build();
        $data['representative'] = ['name' => 'Rafi', 'phone' => '01700000000'];

        $id = Services::sponsors()->createSponsor($data, $this->corporate);
        Sponsor::findOrFail($id)->eventDays()->createMany([
            ['event_date' => '2026-12-08'],
            ['event_date' => '2026-12-09'],
        ]);
        Services::sponsors()->finalizeDeal($id, $this->corporate);

        return $id;
    }

    // Walks the chain up to "O&M approved", so gate passes are unlocked.
    private function approveBoth(int $id): void
    {
        $service = Services::approvals();
        $service->claimSponsor($id, $this->admin);
        $service->submitApproval($id, Office::StudentAffairs, null, $this->admin);
        $service->decideApproval($id, Office::StudentAffairs, true, null, $this->admin);
        $service->submitApproval($id, Office::OpsManagement, null, $this->admin);
        $service->decideApproval($id, Office::OpsManagement, true, null, $this->admin);
    }

    public function test_an_admin_member_can_claim_a_finalized_sponsor(): void
    {
        $id = $this->sponsorAtApproval();

        Services::approvals()->claimSponsor($id, $this->admin);

        $this->assertDatabaseHas('assignments', [
            'sponsor_id' => $id, 'user_id' => $this->admin->id, 'team' => 'admin', 'duty' => 'owner', 'how' => 'self',
        ]);
    }

    public function test_a_sponsor_cannot_be_claimed_twice(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);

        $this->expectException(DomainException::class);

        Services::approvals()->claimSponsor($id, $this->admin);
    }

    public function test_an_admin_member_who_does_not_own_the_sponsor_is_refused(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);

        $other = User::factory()->create(['team' => 'admin']);

        $this->expectException(DomainException::class);

        Services::approvals()->submitApproval($id, Office::StudentAffairs, null, new Actor($other->id, $other->name, Team::Admin));
    }

    public function test_ops_management_cannot_be_submitted_before_student_affairs_is_approved(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);

        $this->expectException(DomainException::class);

        Services::approvals()->submitApproval($id, Office::OpsManagement, null, $this->admin);
    }

    public function test_student_affairs_approval_moves_the_sponsor_to_logistics_and_tells_provision(): void
    {
        $id = $this->sponsorAtApproval();
        $service = Services::approvals();

        $service->claimSponsor($id, $this->admin);
        $service->submitApproval($id, Office::StudentAffairs, 'SA-77', $this->admin);
        $service->decideApproval($id, Office::StudentAffairs, true, null, $this->admin);

        $this->assertSame(Stage::Logistics, Sponsor::findOrFail($id)->stage);
        $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => 'provision']);
    }

    public function test_a_rejection_keeps_the_stage_and_tells_corporate(): void
    {
        $id = $this->sponsorAtApproval();
        $service = Services::approvals();

        $service->claimSponsor($id, $this->admin);
        $service->submitApproval($id, Office::StudentAffairs, null, $this->admin);
        $service->decideApproval($id, Office::StudentAffairs, false, 'Form incomplete', $this->admin);

        $this->assertSame(Stage::Approval, Sponsor::findOrFail($id)->stage);
        $this->assertDatabaseHas('approvals', ['sponsor_id' => $id, 'office' => 'student_affairs', 'status' => 'rejected']);
        $this->assertDatabaseHas('notices', ['sponsor_id' => $id, 'team' => 'corporate']);
    }

    public function test_gate_passes_stay_locked_until_ops_management_approves(): void
    {
        $id = $this->sponsorAtApproval();
        Services::approvals()->claimSponsor($id, $this->admin);
        $dayId = Sponsor::findOrFail($id)->eventDays()->firstOrFail()->id;

        $this->expectException(DomainException::class);

        Services::approvals()->markGatePass($id, $dayId, 'entry', $this->admin);
    }

    public function test_gate_pass_approval_completes_when_every_day_has_both_passes(): void
    {
        $id = $this->sponsorAtApproval();
        $this->approveBoth($id);
        $service = Services::approvals();

        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $service->markGatePass($id, $day->id, 'entry', $this->admin);
            $service->markGatePass($id, $day->id, 'exit', $this->admin);
        }

        $this->assertDatabaseHas('approvals', ['sponsor_id' => $id, 'office' => 'security_gate_pass', 'status' => 'approved']);
    }

    public function test_the_coordinator_can_assign_a_sponsor_to_an_admin_member(): void
    {
        $id = $this->sponsorAtApproval();
        $coordinator = $this->actorFor('coordinator');

        Services::approvals()->assignSponsor($id, $this->admin->id, $coordinator);

        $this->assertDatabaseHas('assignments', ['sponsor_id' => $id, 'user_id' => $this->admin->id, 'how' => 'assigned']);
    }
}
```

Run `php artisan test` and show me the full result. Expected: Days 1 to 3 plus 7 + 8 = 15 new tests, all green. If a feature test fails because a name differs from my code (for example the `event_date` column or the pass values), fix the name in the real code or migration, NOT in the test unless the test itself is wrong, and tell me what you changed. If anything else fails, show me the error and propose the smallest fix before changing code.

Suggested commit message when I ask: `Add Admin approval service and Proxy`

## Part B: Admin screens (Steps 6 to 9)

The design is in `docs/ui-prototype/CAPTrack_UI_Prototype_v2.pdf`. Read the PDF page for each step before building it.

## Step 6: Admin navigation, routes and layout

1. Generalise the Day 3 team middleware (the one that limits `/corporate`) into one middleware that takes the allowed teams as parameters, for example `team:admin,coordinator`. `/corporate` must keep working exactly as before.
2. Add a route group `/admin` for the Admin and Coordinator teams. Routes: `/admin` (dashboard), `/admin/pool` (sponsor pool), `/admin/sponsors/{sponsor}` (approvals and gate passes).
3. In the shared sidebar, the Admin team's menu is: Dashboard, Sponsor pool (with a small amber count badge of unclaimed sponsors), My sponsors (links to the dashboard table). After login, an Admin member goes to `/admin`.
4. Show me the route list and the files you made. Do not build the pages yet.

## Step 7: Admin dashboard (PDF page 5)

Build one Livewire component, at most four blocks:
- **Four summary cards.** Waiting to be claimed: finalized sponsors with no Admin owner (not cancelled). My sponsors: sponsors I own, with "N fully approved" meaning all three approvals approved. Approvals pending: my sponsors' Student Affairs and O&M rows with status `submitted`, split as "Student Affairs N · O&M N". Gate passes due this week: my sponsors whose O&M is approved and that have an event day within the next 7 days with a pass still `pending`.
- **My sponsors table:** sponsor, event days (first to last, like "8 to 9 Dec"), progress as three small steps 1 Student Affairs, 2 O&M, 3 Gate pass (teal tick when approved, amber dots when submitted or pending, a lock when it cannot start yet), and a "Next step" text: "Submit to Student Affairs" / "Student Affairs reply due" / "Submit to O&M" / "Follow up with O&M office" / "Collect gate passes" / "All done". Each row links to `/admin/sponsors/{sponsor}`.
- **Needs action card:** (a) a line "N sponsors waiting to be claimed" with the names and an "Open pool" link, (b) one line per sponsor of mine whose submitted application is 2 or more days old ("O&M reply overdue, submitted 22 Nov"), (c) one line for gate passes due this week, (d) the unread `notices` for the `admin` team, each with a "Mark as read" button that sets `read_at`.

## Step 8: Sponsor pool (PDF page 6)

One Livewire component:
- Three tabs: Unclaimed, Claimed by me, All Admin sponsors (with counts).
- A card per sponsor: name, "Finalized on <date> by <member>" (use `finalized_at` and the activity log or the sponsor's creator), event days, people coming (count of representatives), special approvals (electricity and the sponsor's setup needs, or "None"), and two buttons: "Take responsibility" (calls `Services::approvals()->claimSponsor()`) and "View details" (to the approvals page).
- A "Recently claimed by the Admin team" table: sponsor, owner, how ("Self-claimed" or "Assigned by <coordinator name>", using `assignments.how` and `assigned_by`), claimed date. Newest first, limit 8.

## Step 9: Approvals and gate passes (PDF page 7)

One Livewire component for `/admin/sponsors/{sponsor}`:
- Header: sponsor name, type, event days, owner. If the sponsor is not claimed by me, show a "Take responsibility" button and keep everything else read-only.
- Three numbered panels, in order:
  1. **Student Affairs approval.** Buttons depend on the status: pending shows "Mark submitted" (with an optional reference box); submitted shows "Mark approved" and "Rejected" (rejected asks for a reason); approved shows the date and the line "Provision has been told they can start planning."; rejected shows the reason and a "Submit again" button.
  2. **Operations & Management: electronics and special approvals.** Same buttons, but the panel is locked (grey with a lock and "Opens after Student Affairs approves") until Student Affairs is approved. Show "Asking for: <items and electricity>" from the sponsor.
  3. **Gate passes from the Security Office.** Locked until O&M approves. Once open, one row per event day with two buttons, "Mark entry pass issued" and "Mark exit pass issued", turning into a teal "Issued" chip.
- A right-hand side card "For the applications from Corporate": people coming (name and phone from representatives), items they bring (one per line from `items`), electricity (yes, with the socket note, or no), and the team (the Corporate representative and the Provision member, if any).
- Use `Services::approvals()` for every button. A locked button must also be refused by the service (it is), so the screen only needs to explain, not enforce.

## Step 10: Check, tidy, finish

1. Run `php artisan test` and show me the result. Everything must be green.
2. Run `vendor/bin/pint` once, then `php artisan test` again.
3. Tell me how to click through the check. I will do it myself:
   - Log in as the Corporate member, add a sponsor with an amount, a representative and two event days, mark it Finalized.
   - Log in as the Admin member: the sponsor is in the pool, claim it. On its page, mark Student Affairs submitted, then approved. Check that the O&M panel unlocks, and that the Corporate tracker shows the sponsor in Logistics.
   - Submit and approve O&M, then mark entry and exit passes for both days. Check that the gate pass panel turns teal.
   - Log in as Corporate and try to open `/admin`: it must redirect.

Suggested commit message when I ask: `Add Admin screens`

## Done when

- `php artisan test` is fully green (Days 1 to 3, plus 15 new tests).
- An Admin member can claim a sponsor, and the Coordinator can assign one.
- Approving Student Affairs moves the sponsor to Logistics and creates a notice for Provision.
- O&M cannot be submitted before Student Affairs; gate passes cannot be logged before O&M approval; the screens explain why.
- A rejection creates notices for Corporate and the Coordinator and keeps the stage.
- A Corporate member who tries an Admin action is refused, and `activity_logs` shows the attempt.
- Pint has been run and nothing else was changed.

Do NOT build the Provision or Coordinator screens. Those are Days 5 and 6.
