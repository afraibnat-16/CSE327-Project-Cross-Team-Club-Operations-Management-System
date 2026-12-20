<?php

use App\Enums\BoothLocation;
use App\Enums\Office;
use App\Enums\Stage;
use App\Enums\Team;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Adapter\EloquentSponsorAdapter;
use App\Patterns\Facade\StageTracker;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

// Setup planning (PDF page 9): a list of approved booths on the left, the selected booth on the right.
// This page never saves anything itself; every change goes through Services::logistics().
new #[Layout('components.layouts.app')] class extends Component {
    public string $errorMessage = '';

    // The booth chosen in the list (from the URL /provision/setup/{sponsor}).
    public ?int $sponsorId = null;

    /** Remember which booth the URL asked for. */
    public function mount(?int $sponsor = null): void
    {
        $this->sponsorId = $sponsor;
    }

    /** Run one Provision action and show a refusal in the red banner instead of failing. */
    private function run(callable $action): void
    {
        $this->errorMessage = '';

        try {
            $action(Services::logistics(), Actor::fromUser(auth()->user()));
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** The spot drop-down changed for one event day. */
    public function setSpot(int $eventDayId, string $spot): void
    {
        $location = BoothLocation::tryFrom($spot);

        if ($location === null) {
            $this->errorMessage = 'That spot does not exist.';

            return;
        }

        $this->run(fn ($service, $actor) => $service->setLocation($eventDayId, $location, $actor));
    }

    /** The Not yet / Done buttons for one event day. */
    public function setDone(int $eventDayId, bool $done): void
    {
        $this->run(fn ($service, $actor) => $service->setSetupDone($eventDayId, $done, $actor));
    }

    /** Add a member to the setup crew. */
    public function addCrew(int $sponsorId, int $userId): void
    {
        $this->run(fn ($service, $actor) => $service->addCrewMember($sponsorId, $userId, $actor));
    }

    /** Take a member off the setup crew. */
    public function removeCrew(int $sponsorId, int $userId): void
    {
        $this->run(fn ($service, $actor) => $service->removeCrewMember($sponsorId, $userId, $actor));
    }

    /** Collect everything the page shows. */
    public function with(): array
    {
        // Only booths Student Affairs has approved (never Negotiation, Approval or Cancelled).
        $booths = Sponsor::query()
            ->whereIn('stage', [Stage::Logistics->value, Stage::Ready->value, Stage::OnCampus->value, Stage::Completed->value])
            ->with(['eventDays', 'approvals', 'representatives', 'assignments.user'])
            ->orderBy('organization_name')
            ->get();

        // The booth from the URL, or the first one in the list.
        $selected = $booths->firstWhere('id', $this->sponsorId) ?? $booths->first();

        $crew = $selected?->assignments->where('team', 'provision')->where('duty', 'crew')->values() ?? collect();

        return [
            'booths' => $booths,
            'selected' => $selected,
            'crew' => $crew,
            // Provision members who are not on this crew yet.
            'available' => $selected
                ? User::where('team', Team::Provision->value)->whereNotIn('id', $crew->pluck('user_id'))->orderBy('name')->get()
                : collect(),
            // The Facade tells us what is still missing (it hides the Composite checklist behind it).
            'missing' => $selected && $selected->stage === Stage::Logistics
                ? (new StageTracker)->evaluate(new EloquentSponsorAdapter($selected))->missing
                : [],
            // Once the booth has arrived, the plan is read-only.
            'locked' => $selected !== null && in_array($selected->stage, [Stage::OnCampus, Stage::Completed], true),
        ];
    }

    /** Short text for a sponsor's days, like "8 to 9 Dec". */
    private function daysText(Sponsor $sponsor): string
    {
        $first = $sponsor->eventDays->min('event_date');
        $last = $sponsor->eventDays->max('event_date');

        if ($first === null) {
            return 'No event days';
        }

        return $first->eq($last) ? $first->format('j M') : $first->format('j').' to '.$last->format('j M');
    }

    /** The chip shown beside a booth in the list: label and colour. */
    private function chip(Sponsor $sponsor): array
    {
        $hasCrew = $sponsor->assignments->where('team', 'provision')->where('duty', 'crew')->isNotEmpty();

        if (! $hasCrew) {
            return ['No crew', 'bg-amber-100 text-amber-800'];
        }

        return $sponsor->setup_arranged
            ? ['Set up', 'bg-teal-100 text-teal-800']
            : ['Not set up', 'bg-amber-100 text-amber-800'];
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        <header>
            <h1 class="text-3xl font-bold">Setup planning</h1>
            <p class="mt-1 text-sm text-slate-600">Only booths approved by Student Affairs appear here.</p>
        </header>

        {{-- A refused action shows its message here, never a stack trace. --}}
        @if ($errorMessage !== '')
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errorMessage }}</div>
        @endif

        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,2fr)]">
            {{-- Left: the booths --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">Booths</h2><span class="text-sm text-slate-500">{{ $booths->count() }}</span></div>
                <div class="space-y-2">
                    @forelse ($booths as $booth)
                        @php [$chipText, $chipStyle] = $this->chip($booth); @endphp
                        <a href="{{ route('provision.setup.show', $booth) }}" wire:navigate
                            class="flex items-center justify-between gap-2 rounded-xl border px-4 py-3 {{ $selected?->id === $booth->id ? 'border-blue-300 bg-blue-50' : 'border-slate-200 hover:bg-slate-50' }}">
                            <span><span class="block text-sm font-semibold">{{ $booth->organization_name }}</span><span class="block text-xs text-slate-500">{{ $this->daysText($booth) }}</span></span>
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $chipStyle }}">{{ $chipText }}</span>
                        </a>
                    @empty
                        <p class="py-6 text-center text-sm text-slate-500">No booth has been approved by Student Affairs yet.</p>
                    @endforelse
                </div>
            </section>

            {{-- Right: the selected booth --}}
            @if ($selected)
                <div class="space-y-5">
                    <section class="rounded-xl border border-slate-200 bg-white p-5">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-lg font-bold">{{ $selected->organization_name }}</h2>
                            <span class="text-sm text-slate-600">{{ $this->daysText($selected) }}{{ $selected->requires_electricity ? ' · needs electricity' : '' }}</span>
                        </div>

                        @if ($locked)
                            <p class="mb-3 rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-600">This booth has arrived, so its plan can no longer be changed.</p>
                        @endif

                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[480px] text-left text-sm">
                                <thead><tr class="border-b border-slate-200 text-xs font-semibold text-slate-500"><th class="px-2 py-2">Event day</th><th class="px-2 py-2">Location</th><th class="px-2 py-2">Booth set up?</th></tr></thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($selected->eventDays->sortBy('event_date') as $day)
                                        <tr wire:key="day-{{ $day->id }}">
                                            <td class="whitespace-nowrap px-2 py-3 font-semibold">{{ $day->event_date->format('D j M') }}</td>
                                            <td class="px-2 py-3">
                                                <select wire:change="setSpot({{ $day->id }}, $event.target.value)" @disabled($locked) aria-label="Spot for {{ $day->event_date->format('j M') }}"
                                                    class="w-full max-w-[220px] rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:bg-slate-100">
                                                    @if ($day->location === null)<option value="" selected disabled>Choose a spot</option>@endif
                                                    @foreach (BoothLocation::options() as $option)
                                                        <option value="{{ $option }}" @selected($day->location === $option)>{{ $option }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-2 py-3">
                                                <div class="inline-flex overflow-hidden rounded-lg border border-slate-300 text-sm font-semibold">
                                                    <button type="button" wire:click="setDone({{ $day->id }}, false)" @disabled($locked) class="px-3 py-2 {{ ! $day->setup_done ? 'bg-cap-blue text-white' : 'bg-white text-slate-700' }}">Not yet</button>
                                                    <button type="button" wire:click="setDone({{ $day->id }}, true)" @disabled($locked) class="px-3 py-2 {{ $day->setup_done ? 'bg-cap-blue text-white' : 'bg-white text-slate-700' }}">Done</button>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-3 text-xs text-slate-500">Options: {{ implode(', ', BoothLocation::options()) }}.</p>
                    </section>

                    <div class="grid gap-5 md:grid-cols-2">
                        {{-- Setup crew --}}
                        <section class="rounded-xl border border-slate-200 bg-white p-5">
                            <h2 class="mb-3 font-bold">Setup crew</h2>
                            <div class="flex flex-wrap gap-2">
                                @forelse ($crew as $member)
                                    <span wire:key="crew-{{ $member->id }}" class="inline-flex items-center gap-2 rounded-full border border-slate-200 py-1 pl-1 pr-3 text-sm">
                                        <span class="flex size-7 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-blue-800">{{ $member->user->initials() }}</span>
                                        {{ $member->user->name }}
                                        @unless ($locked)
                                            <button type="button" wire:click="removeCrew({{ $selected->id }}, {{ $member->user_id }})" aria-label="Remove {{ $member->user->name }}" class="text-slate-400 hover:text-red-600">×</button>
                                        @endunless
                                    </span>
                                @empty
                                    <p class="text-sm text-slate-500">Nobody is on the crew yet.</p>
                                @endforelse
                            </div>
                            @if (! $locked && $available->isNotEmpty())
                                <select wire:change="addCrew({{ $selected->id }}, $event.target.value)" aria-label="Add a crew member" class="mt-3 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm font-semibold text-cap-blue">
                                    <option value="" selected disabled>+ Add member</option>
                                    @foreach ($available as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </section>

                        {{-- What the sponsor needs, as typed by Corporate --}}
                        <section class="rounded-xl border border-slate-200 bg-white p-5">
                            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">What they need</h2><span class="text-xs text-slate-500">from Corporate</span></div>
                            <ul class="space-y-1 text-sm">
                                @foreach (preg_split('/\r?\n/', (string) $selected->setup_needs, -1, PREG_SPLIT_NO_EMPTY) as $need)
                                    <li>{{ trim($need) }}</li>
                                @endforeach
                                @if ($selected->requires_electricity)
                                    @php $opsApproved = $selected->approvals->firstWhere('office', Office::OpsManagement->value)?->status === 'approved'; @endphp
                                    <li>1 power socket
                                        <span class="ml-1 rounded-full px-2.5 py-1 text-xs font-semibold {{ $opsApproved ? 'bg-teal-100 text-teal-800' : 'bg-amber-100 text-amber-800' }}">{{ $opsApproved ? 'O&M approved' : 'O&M pending' }}</span>
                                    </li>
                                @endif
                            </ul>
                        </section>
                    </div>

                    {{-- What still blocks the booth from becoming Ready --}}
                    @if ($missing !== [])
                        <section class="rounded-xl border border-amber-200 bg-amber-50 p-5">
                            <h2 class="mb-2 font-bold text-amber-900">Still needed to be Ready</h2>
                            <ul class="list-disc space-y-1 pl-5 text-sm text-amber-900">
                                @foreach ($missing as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </div>
            @endif
        </div>
    </div>
</main>
