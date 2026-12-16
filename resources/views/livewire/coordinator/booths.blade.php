<?php

use App\Enums\Stage;
use App\Models\Sponsor;
use App\Patterns\Adapter\EloquentSponsorAdapter;
use App\Services\BoothSummary;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

// All booths (PDF page 12): every finalized booth with what each team has done.
// It only reads data; it never saves anything.
new #[Layout('components.layouts.app')] class extends Component {
    // Which tab is open: all, waiting, approved or entering.
    public string $tab = 'all';

    // Text typed in the search box.
    public string $search = '';

    /** Switch tab. */
    public function selectTab(string $tab): void
    {
        $this->tab = $tab;
    }

    /** Collect everything the page shows. */
    public function with(): array
    {
        // Every finalized booth that has not been cancelled. Relations are loaded once, not per row.
        $finalized = Sponsor::query()
            ->where('deal_status', 'finalized')
            ->where('stage', '!=', Stage::Cancelled->value)
            ->with(['approvals', 'eventDays', 'assignments'])
            ->orderBy('organization_name')
            ->get();

        $approvedStages = [Stage::Logistics, Stage::Ready, Stage::OnCampus, Stage::Completed];

        // Each tab is a filter on the finalized booths.
        $filters = [
            'all' => ['All finalized', fn ($sponsor) => true],
            'waiting' => ['Waiting for approval', fn ($sponsor) => $sponsor->stage === Stage::Approval],
            'approved' => ['Approved', fn ($sponsor) => in_array($sponsor->stage, $approvedStages, true)],
            'entering' => ['Entering today', fn ($sponsor) => in_array($sponsor->stage, [Stage::Ready, Stage::OnCampus], true)],
        ];

        $tabs = collect($filters)->map(fn ($filter) => ['label' => $filter[0], 'count' => $finalized->filter($filter[1])->count()])->all();

        $filter = $filters[$this->tab][1] ?? $filters['all'][1];
        $search = mb_strtolower(trim($this->search));

        $rows = $finalized->filter($filter)
            ->filter(fn ($sponsor) => $search === '' || str_contains(mb_strtolower($sponsor->organization_name), $search))
            ->map(function ($sponsor) {
                // The two facts BoothSummary cannot read from SponsorData itself.
                $claimed = $sponsor->assignments->where('team', 'admin')->where('duty', 'owner')->isNotEmpty();
                $hasCrew = $sponsor->assignments->where('team', 'provision')->where('duty', 'crew')->isNotEmpty();
                $data = new EloquentSponsorAdapter($sponsor);

                return [
                    'sponsor' => $sponsor,
                    'corporate' => BoothSummary::corporate($data),
                    'admin' => BoothSummary::admin($data, $claimed),
                    'provision' => BoothSummary::provision($data, $hasCrew),
                    'overall' => BoothSummary::overall($data, $claimed),
                ];
            })->values();

        return ['tabs' => $tabs, 'rows' => $rows];
    }

    /** Short text for a sponsor's days, like "8 to 9 Dec". */
    private function daysText(Sponsor $sponsor): string
    {
        $first = $sponsor->eventDays->min('event_date');
        $last = $sponsor->eventDays->max('event_date');

        if ($first === null) {
            return '–';
        }

        return $first->eq($last) ? $first->format('j M') : $first->format('j').' to '.$last->format('j M');
    }

    /** The colour of a status chip: teal for done, amber for waiting, red only for cancelled. */
    private function chip(string $word): string
    {
        return match ($word) {
            'Done', 'Set up', 'Ready', 'On Campus', 'Completed' => 'bg-teal-100 text-teal-800',
            'Unclaimed', 'No crew', 'Student Affairs', 'O&M', 'Gate pass', 'Planning', 'Waiting for Admin' => 'bg-amber-100 text-amber-800',
            'Cancelled' => 'bg-red-100 text-red-700',
            '–' => 'bg-slate-100 text-slate-500',
            default => 'bg-blue-100 text-blue-800',
        };
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        <header>
            <h1 class="text-3xl font-bold">Booths</h1>
            <p class="mt-1 text-sm text-slate-600">Read across a row to see which team is holding a booth up.</p>
        </header>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1">
                @foreach ($tabs as $key => $tabInfo)
                    <button type="button" wire:click="selectTab('{{ $key }}')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-white text-cap-blue shadow-sm' : 'text-slate-600' }}">
                        {{ $tabInfo['label'] }} <span class="ml-1 text-xs">{{ $tabInfo['count'] }}</span>
                    </button>
                @endforeach
            </div>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search booths" aria-label="Search booths" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:w-64">
        </div>

        <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="w-full min-w-[760px] border-collapse text-left text-sm">
                <thead><tr class="border-b border-slate-200 text-xs font-semibold text-slate-500">
                    <th class="px-4 py-3">Booth</th><th class="px-3 py-3">Event days</th><th class="px-3 py-3">Corporate</th><th class="px-3 py-3">Admin</th><th class="px-3 py-3">Provision</th><th class="px-3 py-3">Overall</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        <tr wire:key="booth-{{ $row['sponsor']->id }}">
                            <td class="px-4 py-3"><a href="{{ route('corporate.sponsors.show', $row['sponsor']) }}" wire:navigate class="font-semibold hover:text-cap-blue">{{ $row['sponsor']->organization_name }}</a></td>
                            <td class="whitespace-nowrap px-3 py-3 text-slate-600">{{ $this->daysText($row['sponsor']) }}</td>
                            @foreach (['corporate', 'admin', 'provision', 'overall'] as $column)
                                <td class="px-3 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $this->chip($row[$column]) }}">{{ $row[$column] }}</span></td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No booths match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</main>
