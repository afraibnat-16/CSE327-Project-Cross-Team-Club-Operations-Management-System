<?php

use App\Enums\BoothLocation;
use App\Enums\Office;
use App\Enums\Stage;
use App\Enums\Team;
use App\Models\Notice;
use App\Models\Sponsor;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

// Provision dashboard (PDF page 8): summary cards, the arena map and what needs action.
// This page never saves anything itself; every change goes through Services::logistics().
new #[Layout('components.layouts.app')] class extends Component {
    public string $errorMessage = '';

    // The event date shown on the map (null means "pick the default").
    public ?string $date = null;

    // The arena spot whose booth list is open (for example "NAC-Front"), or null.
    public ?string $openSpot = null;

    /** Show the map for another event date. */
    public function selectDate(string $date): void
    {
        $this->date = $date;
        $this->openSpot = null;
    }

    /** Open (or close) the list of booths for one spot. */
    public function toggleSpot(string $spot): void
    {
        $this->openSpot = $this->openSpot === $spot ? null : $spot;
    }

    /** Put one booth's event day on a spot. */
    public function assignSpot(int $eventDayId, string $spot): void
    {
        $this->errorMessage = '';
        $location = BoothLocation::tryFrom($spot);

        if ($location === null) {
            $this->errorMessage = 'That spot does not exist.';

            return;
        }

        try {
            Services::logistics()->setLocation($eventDayId, $location, Actor::fromUser(auth()->user()));
            $this->openSpot = null;
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Mark one Provision notice as read. */
    public function markAsRead(int $noticeId): void
    {
        $this->errorMessage = '';

        try {
            Services::logistics()->markNoticeAsRead($noticeId, Actor::fromUser(auth()->user()));
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Collect everything the page shows. */
    public function with(): array
    {
        // Booths Student Affairs has approved and that are still in play.
        $sponsors = Sponsor::query()
            ->whereIn('stage', [Stage::Logistics->value, Stage::Ready->value, Stage::OnCampus->value])
            ->with(['eventDays', 'approvals', 'assignments'])
            ->orderBy('organization_name')
            ->get();

        // Every distinct event date of those booths, oldest first.
        $dates = $sponsors->flatMap(fn ($sponsor) => $sponsor->eventDays)
            ->map(fn ($day) => $day->event_date->format('Y-m-d'))
            ->unique()->sort()->values();

        // Default date: the next upcoming one, or the first one if they are all past.
        $upcoming = $dates->first(fn ($date) => $date >= today()->format('Y-m-d'));
        $selected = $this->date !== null && $dates->contains($this->date) ? $this->date : ($upcoming ?? $dates->first());

        // The booths on the selected date, each with its event day.
        $daysOnDate = $sponsors->flatMap(fn ($sponsor) => $sponsor->eventDays
            ->filter(fn ($day) => $day->event_date->format('Y-m-d') === $selected)
            ->map(fn ($day) => ['sponsor' => $sponsor, 'day' => $day]));

        $hasCrew = fn ($sponsor) => $sponsor->assignments->where('team', 'provision')->where('duty', 'crew')->isNotEmpty();
        $planned = $sponsors->filter(fn ($sponsor) => in_array($sponsor->stage, [Stage::Logistics, Stage::Ready], true));

        $noCrew = $planned->reject($hasCrew)->values();
        $setupDone = $sponsors->filter(fn ($sponsor) => $sponsor->setup_arranged)->values();

        // Electricity is needed but Operations & Management has not approved yet.
        $electricityPending = $planned->filter(fn ($sponsor) => $sponsor->requires_electricity
            && $sponsor->approvals->firstWhere('office', Office::OpsManagement->value)?->status !== 'approved')->values();

        return [
            'sponsors' => $sponsors,
            'dates' => $dates,
            'selected' => $selected,
            'daysUntilFirst' => $upcoming ? today()->diffInDays(\Illuminate\Support\Carbon::parse($upcoming)) : null,
            'toPlan' => $sponsors->filter(fn ($sponsor) => $sponsor->stage === Stage::Logistics)->count(),
            'spotsChosen' => $daysOnDate->filter(fn ($item) => $item['day']->location !== null)->count(),
            'daysOnDate' => $daysOnDate,
            'noCrew' => $noCrew,
            'setupDone' => $setupDone,
            'electricityPending' => $electricityPending,
            'notices' => Notice::where('team', Team::Provision->value)->whereNull('read_at')->latest()->take(6)->get(),
        ];
    }

    /** Short text for a sponsor's days, like "8 to 9 Dec". */
    private function daysText(Sponsor $sponsor): string
    {
        $first = $sponsor->eventDays->min('event_date');
        $last = $sponsor->eventDays->max('event_date');

        if ($first === null) {
            return 'No event days yet';
        }

        return $first->eq($last) ? $first->format('j M') : $first->format('j').' to '.$last->format('j M');
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        <header>
            <h1 class="text-3xl font-bold">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ auth()->user()->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ now()->format('l j F Y') }} ·
                @if ($daysUntilFirst === null)
                    no upcoming event days
                @elseif ($daysUntilFirst === 0)
                    event day is today
                @else
                    first event day in {{ $daysUntilFirst }} {{ $daysUntilFirst === 1 ? 'day' : 'days' }}
                @endif
            </p>
        </header>

        {{-- A refused action shows its message here, never a stack trace. --}}
        @if ($errorMessage !== '')
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errorMessage }}</div>
        @endif

        {{-- Block 1: four summary cards --}}
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl border border-slate-200 bg-cap-blue p-5 text-white">
                <p class="text-sm font-medium">Booths to plan</p><p class="mt-2 text-3xl font-bold">{{ $toPlan }}</p><p class="mt-2 text-sm">Student Affairs approved</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">Spots chosen</p><p class="mt-2 text-3xl font-bold">{{ $spotsChosen }} of {{ $daysOnDate->count() }}</p>
                <p class="mt-2 text-sm text-slate-600">{{ $selected ? 'for '.\Illuminate\Support\Carbon::parse($selected)->format('j M') : 'no event days yet' }}</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">Setup crew missing</p><p class="mt-2 text-3xl font-bold text-amber-700">{{ $noCrew->count() }}</p>
                <p class="mt-2 text-sm text-slate-600">{{ $noCrew->take(2)->pluck('organization_name')->join(', ') ?: 'Every booth has a crew' }}</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">Setups done</p><p class="mt-2 text-3xl font-bold text-teal-700">{{ $setupDone->count() }}</p>
                <p class="mt-2 text-sm text-slate-600">{{ $setupDone->take(2)->pluck('organization_name')->join(', ') ?: 'None yet' }}</p>
            </article>
        </section>

        <div class="grid items-start gap-5 xl:grid-cols-[1.2fr_0.8fr]">
            {{-- Block 2: the second-floor arena map --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold">Second-floor arena{{ $selected ? ' on '.\Illuminate\Support\Carbon::parse($selected)->format('j M') : '' }}</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($dates as $date)
                            <button type="button" wire:click="selectDate('{{ $date }}')"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold {{ $date === $selected ? 'bg-cap-blue text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50' }}">{{ \Illuminate\Support\Carbon::parse($date)->format('j M') }}</button>
                        @endforeach
                        <span class="text-xs text-slate-500">tap a spot to change it</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    @foreach (BoothLocation::cases() as $spot)
                        @php
                            $here = $daysOnDate->filter(fn ($item) => $item['day']->location === $spot->value)->values();
                            $first = $here->first();
                            // Teal when the booth's day is set up, amber when it is not.
                            $style = $first === null
                                ? 'border-dashed border-slate-300 bg-slate-50 text-slate-500'
                                : ($first['day']->setup_done ? 'border-teal-300 bg-teal-50 text-teal-900' : 'border-amber-300 bg-amber-50 text-amber-900');
                        @endphp
                        <div>
                            <button type="button" wire:click="toggleSpot('{{ $spot->value }}')" class="h-24 w-full rounded-xl border p-3 text-left {{ $style }} {{ $openSpot === $spot->value ? 'ring-2 ring-cap-blue' : '' }}">
                                <span class="block text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $spot->label() }}</span>
                                @if ($first === null)
                                    <span class="mt-2 block text-sm">Free</span>
                                @else
                                    <span class="mt-2 block text-sm font-bold">{{ $first['sponsor']->organization_name }}</span>
                                    @if ($here->count() > 1)
                                        <span class="mt-1 block text-xs font-semibold text-amber-700">+{{ $here->count() - 1 }} shared</span>
                                    @endif
                                @endif
                            </button>

                            {{-- The small list that opens when a spot is tapped --}}
                            @if ($openSpot === $spot->value)
                                <div class="mt-2 rounded-lg border border-slate-200 bg-white p-2 shadow-sm">
                                    <p class="px-2 py-1 text-xs font-semibold text-slate-500">Put a booth in {{ $spot->label() }}</p>
                                    @forelse ($daysOnDate->filter(fn ($item) => in_array($item['sponsor']->stage, [\App\Enums\Stage::Logistics, \App\Enums\Stage::Ready], true)) as $item)
                                        <button type="button" wire:click="assignSpot({{ $item['day']->id }}, '{{ $spot->value }}')" class="flex w-full items-center justify-between rounded-md px-2 py-1.5 text-left text-sm hover:bg-slate-50">
                                            <span>{{ $item['sponsor']->organization_name }}</span>
                                            <span class="text-xs text-slate-500">{{ $item['day']->location ?? 'no spot' }}</span>
                                        </button>
                                    @empty
                                        <p class="px-2 py-1 text-xs text-slate-500">No booths to place on this date.</p>
                                    @endforelse
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <p class="mt-4 text-xs text-slate-500">Several booths may share an area if it is large enough; the plan shows one per spot to keep it simple.</p>
            </section>

            {{-- Block 3: what needs action --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 font-bold">Needs action</h2>
                <div class="divide-y divide-slate-100">
                    @foreach ($noCrew as $sponsor)
                        <div class="flex items-start justify-between gap-3 py-3 first:pt-1">
                            <div><p class="text-sm font-semibold">{{ $sponsor->organization_name }} has no setup crew</p><p class="mt-1 text-xs text-slate-600">Event day {{ $this->daysText($sponsor) }}</p></div>
                            <a href="{{ route('provision.setup.show', $sponsor) }}" wire:navigate class="shrink-0 rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-cap-blue">Assign</a>
                        </div>
                    @endforeach
                    @foreach ($electricityPending as $sponsor)
                        <div class="py-3"><p class="text-sm font-semibold">{{ $sponsor->organization_name }} needs electricity</p><p class="mt-1 text-xs text-slate-600">O&amp;M approval still pending</p></div>
                    @endforeach
                    @forelse ($notices as $notice)
                        <div class="flex items-start justify-between gap-3 py-3">
                            <div><p class="text-sm">{{ $notice->message }}</p>@if ($notice->sponsor_id)<a href="{{ route('provision.setup.show', $notice->sponsor_id) }}" wire:navigate class="mt-1 inline-block text-xs font-semibold text-cap-blue">View booth</a>@endif</div>
                            <button type="button" wire:click="markAsRead({{ $notice->id }})" class="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:bg-slate-50">Mark as read</button>
                        </div>
                    @empty
                        @if ($noCrew->isEmpty() && $electricityPending->isEmpty())
                            <p class="py-3 text-sm text-slate-500">Nothing needs action right now.</p>
                        @endif
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</main>
