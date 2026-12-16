<?php

use App\Enums\Stage;
use App\Enums\Team;
use App\Models\Assignment;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

// Assign tasks (PDF page 13): give work nobody has taken to a member, and see who is busy.
// This page never saves anything itself; every change goes through a service.
new #[Layout('components.layouts.app')] class extends Component {
    public string $errorMessage = '';

    // The member picked in each card's drop-down, keyed like "admin-5" or "crew-7".
    public array $choice = [];

    /** Give a sponsor's approvals and gate passes to the chosen Admin member. */
    public function assignAdmin(int $sponsorId): void
    {
        $this->assign("admin-$sponsorId", fn ($userId, $actor) => Services::approvals()->assignSponsor($sponsorId, $userId, $actor));
    }

    /** Put the chosen Provision member on a sponsor's setup crew. */
    public function assignCrew(int $sponsorId): void
    {
        $this->assign("crew-$sponsorId", fn ($userId, $actor) => Services::logistics()->addCrewMember($sponsorId, $userId, $actor));
    }

    /** Run one assignment and show a refusal in the red banner instead of failing. */
    private function assign(string $key, callable $action): void
    {
        $this->errorMessage = '';
        $userId = (int) ($this->choice[$key] ?? 0);

        if ($userId === 0) {
            $this->errorMessage = 'Choose a member first.';

            return;
        }

        try {
            $action($userId, Actor::fromUser(auth()->user()));
            unset($this->choice[$key]);
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Collect everything the page shows. */
    public function with(): array
    {
        // Shared definitions (also used by the sidebar badge): work nobody has taken yet.
        $needAdmin = Sponsor::needsAdminOwner()->with('eventDays')->orderBy('organization_name')->get();
        $needCrew = Sponsor::needsCrew()->with('eventDays')->orderBy('organization_name')->get();

        // Workload: how many active sponsors each member is assigned to.
        $activeIds = Sponsor::whereNotIn('stage', [Stage::Completed->value, Stage::Cancelled->value])->pluck('id');
        $counts = Assignment::whereIn('sponsor_id', $activeIds)->get()->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('sponsor_id')->unique()->count());

        // Admin and Provision first, since those are the members the Coordinator assigns to.
        $order = [Team::Admin->value => 1, Team::Provision->value => 2, Team::Corporate->value => 3];
        $workload = User::active()->whereIn('team', array_keys($order))->orderBy('name')->get()
            ->sortBy(fn ($user) => $order[$user->team->value])->values()
            ->map(fn ($user) => ['user' => $user, 'count' => $counts[$user->id] ?? 0]);

        return [
            'needAdmin' => $needAdmin,
            'needCrew' => $needCrew,
            'admins' => User::active()->where('team', Team::Admin->value)->orderBy('name')->get(),
            'provisionMembers' => User::active()->where('team', Team::Provision->value)->orderBy('name')->get(),
            'workload' => $workload,
            'maxLoad' => max(1, $workload->max('count')),
        ];
    }

    /** Short text for a sponsor's days, like "8 to 9 Dec". */
    private function daysText(Sponsor $sponsor): string
    {
        $first = $sponsor->eventDays->min('event_date');
        $last = $sponsor->eventDays->max('event_date');

        if ($first === null) {
            return 'no event days';
        }

        return $first->eq($last) ? $first->format('j M') : $first->format('j').' to '.$last->format('j M');
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        <header>
            <h1 class="text-3xl font-bold">Assign tasks</h1>
            <p class="mt-1 text-sm text-slate-600">Members can also claim work themselves; this page is for what nobody has taken.</p>
        </header>

        {{-- A refused action shows its message here, never a stack trace. --}}
        @if ($errorMessage !== '')
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errorMessage }}</div>
        @endif

        <div class="grid items-start gap-5 xl:grid-cols-[1.4fr_1fr]">
            {{-- Unassigned work --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">Unassigned work</h2><span class="text-sm text-slate-500">{{ $needAdmin->count() + $needCrew->count() }}</span></div>
                <div class="divide-y divide-slate-100">
                    @foreach ($needAdmin as $sponsor)
                        <div wire:key="admin-{{ $sponsor->id }}" class="flex flex-wrap items-center justify-between gap-3 py-4 first:pt-1">
                            <div class="min-w-[180px] flex-1"><p class="font-semibold">{{ $sponsor->organization_name }}</p><p class="text-xs text-slate-600">Approvals and gate passes · {{ $this->daysText($sponsor) }}</p></div>
                            <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-blue-800">Admin</span>
                            <select wire:model="choice.admin-{{ $sponsor->id }}" aria-label="Choose Admin member for {{ $sponsor->organization_name }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                <option value="">Choose Admin member</option>
                                @foreach ($admins as $admin)<option value="{{ $admin->id }}">{{ $admin->name }}</option>@endforeach
                            </select>
                            <button type="button" wire:click="assignAdmin({{ $sponsor->id }})" class="rounded-lg bg-cap-blue px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Assign</button>
                        </div>
                    @endforeach
                    @foreach ($needCrew as $sponsor)
                        <div wire:key="crew-{{ $sponsor->id }}" class="flex flex-wrap items-center justify-between gap-3 py-4 first:pt-1">
                            <div class="min-w-[180px] flex-1"><p class="font-semibold">{{ $sponsor->organization_name }}</p><p class="text-xs text-slate-600">Setup crew · {{ $this->daysText($sponsor) }}</p></div>
                            <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-blue-800">Provision</span>
                            <select wire:model="choice.crew-{{ $sponsor->id }}" aria-label="Choose Provision member for {{ $sponsor->organization_name }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                <option value="">Choose Provision member</option>
                                @foreach ($provisionMembers as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach
                            </select>
                            <button type="button" wire:click="assignCrew({{ $sponsor->id }})" class="rounded-lg bg-cap-blue px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Assign</button>
                        </div>
                    @endforeach
                    @if ($needAdmin->isEmpty() && $needCrew->isEmpty())
                        <p class="py-3 text-sm text-slate-500">Everything has been taken. Nothing to assign.</p>
                    @endif
                </div>
            </section>

            {{-- Workload bars --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">Workload</h2><span class="text-xs text-slate-500">active sponsors per member</span></div>
                <div class="space-y-4">
                    @foreach ($workload as $row)
                        <div class="flex items-center gap-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-blue-800">{{ $row['user']->initials() }}</span>
                            <div class="w-32 shrink-0"><p class="truncate text-sm font-semibold">{{ $row['user']->name }}</p><p class="text-xs text-slate-500">{{ ucfirst($row['user']->team->value) }}</p></div>
                            <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-2 rounded-full bg-cap-blue" style="width: {{ $row['count'] / $maxLoad * 100 }}%"></div></div>
                            <span class="w-6 text-right text-sm font-bold">{{ $row['count'] }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</main>
