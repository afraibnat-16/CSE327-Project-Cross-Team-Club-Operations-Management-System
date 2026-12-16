<?php

use App\Enums\Stage;
use App\Models\Sponsor;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

// Event day (PDF page 10): a simple gate screen that also works on a phone.
// This page never saves anything itself; every change goes through Services::logistics().
new #[Layout('components.layouts.app')] class extends Component {
    public string $errorMessage = '';

    // The event date being shown (null means "pick the default").
    public ?string $date = null;

    /** Show another event date. */
    public function selectDate(string $date): void
    {
        $this->date = $date;
    }

    /** Record that the booth came in on this event day. */
    public function markEntered(int $eventDayId): void
    {
        $this->errorMessage = '';

        try {
            Services::logistics()->markEntered($eventDayId, Actor::fromUser(auth()->user()));
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Record that the booth left on this event day. */
    public function markExited(int $eventDayId): void
    {
        $this->errorMessage = '';

        try {
            Services::logistics()->markExited($eventDayId, Actor::fromUser(auth()->user()));
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Collect everything the page shows. */
    public function with(): array
    {
        // Booths that can arrive or have arrived. Completed ones stay so a booth that has just left still shows as "Left".
        $sponsors = Sponsor::query()
            ->whereIn('stage', [Stage::Ready->value, Stage::OnCampus->value, Stage::Completed->value])
            ->with(['eventDays', 'representatives'])
            ->orderBy('organization_name')
            ->get();

        $dates = $sponsors->flatMap(fn ($sponsor) => $sponsor->eventDays)
            ->map(fn ($day) => $day->event_date->format('Y-m-d'))
            ->unique()->sort()->values();

        // Default date: today if it is an event day, otherwise the next one, otherwise the first.
        $today = today()->format('Y-m-d');
        $default = $dates->contains($today) ? $today : ($dates->first(fn ($date) => $date >= $today) ?? $dates->first());
        $selected = $this->date !== null && $dates->contains($this->date) ? $this->date : $default;

        // One row per booth that has an event day on the selected date.
        $rows = $sponsors->map(fn ($sponsor) => [
            'sponsor' => $sponsor,
            'day' => $sponsor->eventDays->first(fn ($day) => $day->event_date->format('Y-m-d') === $selected),
        ])->filter(fn ($row) => $row['day'] !== null)->values();

        return [
            'dates' => $dates,
            'selected' => $selected,
            'rows' => $rows,
            'onCampus' => $rows->filter(fn ($row) => $row['day']->arrived_at !== null && $row['day']->left_at === null)->count(),
            'notArrived' => $rows->filter(fn ($row) => $row['day']->arrived_at === null)->pluck('sponsor.organization_name'),
        ];
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-4 text-slate-900 sm:p-5 md:p-8">
    <div class="mx-auto max-w-5xl space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold sm:text-3xl">Event day{{ $selected ? ' · '.Carbon::parse($selected)->format('l j F') : '' }}</h1>
                <p class="mt-1 text-sm text-slate-600">{{ now()->format('g:i A') }} · second-floor arena</p>
            </div>
            <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1">
                @foreach ($dates as $date)
                    <button type="button" wire:click="selectDate('{{ $date }}')"
                        class="min-h-11 rounded-lg px-4 py-2 text-sm font-semibold {{ $date === $selected ? 'bg-white text-cap-blue shadow-sm' : 'text-slate-600' }}">{{ Carbon::parse($date)->format('j M') }}</button>
                @endforeach
            </div>
        </header>

        {{-- A refused action shows its message here, never a stack trace. --}}
        @if ($errorMessage !== '')
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errorMessage }}</div>
        @endif

        <section class="grid gap-3 sm:grid-cols-3">
            <article class="rounded-xl border border-slate-200 bg-cap-blue p-5 text-white">
                <p class="text-sm font-medium">Booths expected today</p><p class="mt-2 text-3xl font-bold">{{ $rows->count() }}</p><p class="mt-2 text-sm">gates open 8:30 AM</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">On campus now</p><p class="mt-2 text-3xl font-bold text-teal-700">{{ $onCampus }}</p><p class="mt-2 text-sm text-slate-600">entered with gate pass</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">Not arrived yet</p><p class="mt-2 text-3xl font-bold text-amber-700">{{ $notArrived->count() }}</p><p class="mt-2 text-sm text-slate-600">{{ $notArrived->take(3)->join(', ') ?: 'Everyone has arrived' }}</p>
            </article>
        </section>

        {{-- One card per booth. One column on a phone, one row on a laptop. --}}
        <section class="space-y-3">
            @forelse ($rows as $row)
                @php
                    $sponsor = $row['sponsor'];
                    $day = $row['day'];
                    [$status, $statusStyle] = $day->left_at !== null
                        ? ['Left', 'bg-slate-100 text-slate-600']
                        : ($day->arrived_at !== null ? ['On campus', 'bg-teal-100 text-teal-800'] : ['Expected', 'bg-amber-100 text-amber-800']);
                @endphp
                <article wire:key="day-{{ $day->id }}" class="grid items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-[1.4fr_auto_auto_auto_auto] sm:gap-5">
                    <div>
                        <p class="font-bold">{{ $sponsor->organization_name }}</p>
                        <p class="text-sm text-slate-500">{{ $day->location ?? 'No spot yet' }} · {{ $sponsor->representatives->count() }} {{ $sponsor->representatives->count() === 1 ? 'person' : 'people' }}</p>
                    </div>
                    <span class="w-fit rounded-full px-3 py-1 text-xs font-semibold {{ $statusStyle }}">{{ $status }}</span>
                    <div class="flex gap-3 text-xs font-semibold">
                        <span class="{{ $day->entry_pass ? 'text-teal-700' : 'text-amber-700' }}">Entry {{ $day->entry_pass ? '✓' : '–' }}</span>
                        <span class="{{ $day->exit_pass ? 'text-teal-700' : 'text-amber-700' }}">Exit {{ $day->exit_pass ? '✓' : '–' }}</span>
                    </div>
                    <div class="text-sm">
                        <span class="block text-xs text-slate-500">Entered</span>
                        <strong>{{ $day->arrived_at?->format('g:i A') ?? 'Not yet' }}</strong>
                        @if ($day->left_at)<span class="block text-xs text-slate-500">Left {{ $day->left_at->format('g:i A') }}</span>@endif
                    </div>
                    <div>
                        @if ($day->arrived_at === null)
                            <button type="button" wire:click="markEntered({{ $day->id }})" class="min-h-12 w-full rounded-xl bg-cap-blue px-5 text-sm font-bold text-white sm:w-40">Mark entered</button>
                        @elseif ($day->left_at === null)
                            <button type="button" wire:click="markExited({{ $day->id }})" class="min-h-12 w-full rounded-xl bg-teal-700 px-5 text-sm font-bold text-white sm:w-40">Mark exited</button>
                        @else
                            <span class="block min-h-12 w-full rounded-xl bg-slate-100 px-5 py-3 text-center text-sm font-semibold text-slate-500 sm:w-40">Done for today</span>
                        @endif
                    </div>
                </article>
            @empty
                <p class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-500">No booths are expected on this date.</p>
            @endforelse
        </section>

        <p class="text-xs text-slate-500">"Mark entered" only works when the entry pass is issued; "Mark exited" needs the exit pass.</p>
    </div>
</main>
