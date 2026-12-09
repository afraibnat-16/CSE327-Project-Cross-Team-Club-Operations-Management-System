<?php

use App\Enums\Team;
use App\Models\Note;
use App\Models\Notice;
use App\Models\Sponsor;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    // Mark only an unread Corporate notice as read.
    public function markAsRead(int $noticeId): void
    {
        Notice::query()
            ->where('id', $noticeId)
            ->where('team', Team::Corporate->value)
            ->whereNull('read_at')
            ->firstOrFail()
            ->update(['read_at' => now()]);
    }

    // Load the dashboard counts, follow-ups, notices, and chart data.
    public function with(): array
    {
        $now = now();
        $monthStart = $now->copy()->startOfMonth();
        $yearStart = $now->copy()->startOfYear();

        $securedThisMonth = Sponsor::where('deal_status', 'finalized')
            ->whereBetween('updated_at', [$monthStart, $now])
            ->count();

        $securedThisYear = Sponsor::where('deal_status', 'finalized')
            ->whereBetween('updated_at', [$yearStart, $now])
            ->count();

        // Group in PHP so this works with both SQLite and MySQL.
        $monthlyCounts = Sponsor::where('deal_status', 'finalized')
            ->whereBetween('updated_at', [$yearStart, $now])
            ->get(['updated_at'])
            ->groupBy(fn (Sponsor $sponsor) => Carbon::parse($sponsor->updated_at)->month)
            ->map->count();

        $chart = collect(range(1, 12))->map(fn (int $month) => [
            'label' => Carbon::create()->month($month)->format('M'),
            'count' => (int) ($monthlyCounts[$month] ?? 0),
        ]);

        return [
            'securedThisMonth' => $securedThisMonth,
            'securedThisYear' => $securedThisYear,
            'negotiatingCount' => Sponsor::where('deal_status', 'negotiating')->count(),
            'cancelledCount' => Sponsor::where('deal_status', 'cancelled')->count(),
            'followUps' => Note::with(['sponsor', 'user'])
                ->whereNotNull('follow_up_on')
                ->whereDate('follow_up_on', '<=', $now->copy()->addDays(7)->toDateString())
                ->orderByDesc('created_at')
                ->take(6)
                ->get(),
            'notices' => Notice::where('team', Team::Corporate->value)
                ->whereNull('read_at')
                ->latest()
                ->take(6)
                ->get(),
            'chart' => $chart,
            'maxCount' => max(1, (int) $chart->max('count')),
        ];
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold">
                    Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }},
                    {{ auth()->user()->name }}
                </h1>
                <p class="mt-1 text-sm text-slate-600">{{ now()->format('l j F Y') }}</p>
            </div>
            <a href="{{ route('corporate.sponsors.create') }}" wire:navigate
               class="rounded-lg bg-cap-blue px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700">
                + New sponsor
            </a>
        </header>

        {{-- Block 1: the four dashboard counts. --}}
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['Secured this month', $securedThisMonth, 'bg-cap-blue text-white'],
                ['Secured this year', $securedThisYear, 'bg-white'],
                ['In negotiation', $negotiatingCount, 'bg-white'],
                ['Cancelled this year', $cancelledCount, 'bg-white'],
            ] as [$label, $count, $style])
                <article class="rounded-xl border border-slate-200 p-5 {{ $style }}">
                    <p class="text-sm font-medium opacity-85">{{ $label }}</p>
                    <p class="mt-2 text-3xl font-bold">{{ $count }}</p>
                </article>
            @endforeach
        </section>

        <div class="grid gap-5 lg:grid-cols-2">
            {{-- Block 2: notes with follow-up dates in the next seven days or earlier. --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="font-bold">Follow-ups due</h2>
                    <span class="text-xs text-slate-500">From your notes</span>
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse ($followUps as $note)
                        <a href="{{ route('corporate.sponsors.show', $note->sponsor_id) }}"
                           wire:navigate
                           class="block py-3 first:pt-1 hover:text-cap-blue">
                            <div class="flex items-center justify-between gap-3">
                                <strong class="text-sm">
                                    {{ $note->sponsor?->organization_name ?? 'Sponsor removed' }}
                                </strong>
                                <span class="rounded-full bg-cap-amber px-3 py-1 text-xs font-semibold text-amber-800">
                                    {{ $note->follow_up_on->isPast() ? 'Overdue' : 'Due '.$note->follow_up_on->format('j M') }}
                                </span>
                            </div>
                            <p class="mt-1 truncate text-sm text-slate-600">{{ $note->body }}</p>
                        </a>
                    @empty
                        <p class="py-4 text-sm text-slate-500">No follow-ups due this week.</p>
                    @endforelse
                </div>
            </section>

            {{-- Block 3: unread notices for the Corporate team. --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="font-bold">Needs action</h2>
                    <span class="text-xs text-slate-500">Unread notices</span>
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse ($notices as $notice)
                        <div class="flex items-start justify-between gap-4 py-3 first:pt-1">
                            <div>
                                <p class="text-sm">{{ $notice->message }}</p>
                                @if ($notice->sponsor_id)
                                    <a class="mt-1 inline-block text-xs font-semibold text-cap-blue"
                                       href="{{ route('corporate.sponsors.show', $notice->sponsor_id) }}"
                                       wire:navigate>
                                        View sponsor
                                    </a>
                                @endif
                            </div>
                            <button type="button"
                                    wire:click="markAsRead({{ $notice->id }})"
                                    class="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:bg-slate-50">
                                Mark as read
                            </button>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-slate-500">No unread notices.</p>
                    @endforelse
                </div>
            </section>

            {{-- Block 4: a simple chart made from Tailwind-sized bars. --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2">
                <div class="mb-5 flex items-center justify-between">
                    <h2 class="font-bold">Sponsors secured per month</h2>
                    <span class="text-sm text-slate-500">{{ now()->year }}</span>
                </div>

                <div class="flex h-44 items-end justify-between gap-2 border-b border-slate-100 px-2">
                    @foreach ($chart as $bar)
                        <div class="flex h-full flex-1 flex-col items-center justify-end gap-2">
                            <span class="text-xs font-semibold">{{ $bar['count'] ?: '' }}</span>
                            <div class="w-full max-w-12 rounded-t-md {{ $bar['count'] ? 'bg-cap-blue' : 'bg-blue-100' }}"
                                 style="height: {{ max(6, (int) round(($bar['count'] / $maxCount) * 110)) }}px">
                            </div>
                            <span class="text-xs text-slate-600">{{ $bar['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</main>
