<?php

use App\Enums\Office;
use App\Enums\Stage;
use App\Models\ActivityLog;
use App\Models\Sponsor;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

// Coordinator dashboard (PDF page 11): one view of all three teams.
// It only reads data; it never saves anything.
new #[Layout('components.layouts.app')] class extends Component {
    /** Collect everything the page shows. */
    public function with(): array
    {
        $sponsors = Sponsor::with(['approvals', 'eventDays'])->get();

        // Shared definitions (also used by the sidebar badge): work nobody has taken yet.
        $unowned = Sponsor::needsAdminOwner()->orderBy('finalized_at')->get();
        $noCrew = Sponsor::needsCrew()->with('eventDays')->orderBy('organization_name')->get();

        $inStage = fn (Stage ...$stages) => $sponsors->filter(fn ($sponsor) => in_array($sponsor->stage, $stages, true))->count();
        $waitingForAdmin = $unowned->where('stage', Stage::Approval)->count();

        // 1. The pipeline: how many sponsors sit at each step, and which team holds them.
        $pipeline = [
            ['label' => 'In negotiation', 'count' => $inStage(Stage::Negotiation), 'note' => 'Corporate', 'tone' => 'text-cap-blue'],
            ['label' => 'Waiting for Admin', 'count' => $waitingForAdmin, 'note' => 'unclaimed', 'tone' => 'text-orange-700'],
            ['label' => 'Getting approvals', 'count' => $inStage(Stage::Approval) - $waitingForAdmin, 'note' => 'Admin', 'tone' => 'text-cap-blue'],
            ['label' => 'Setup planning', 'count' => $inStage(Stage::Logistics), 'note' => 'Provision', 'tone' => 'text-cap-blue'],
            ['label' => 'Ready', 'count' => $inStage(Stage::Ready, Stage::OnCampus), 'note' => $inStage(Stage::Completed).' completed', 'tone' => 'text-teal-700'],
            ['label' => 'Cancelled', 'count' => $inStage(Stage::Cancelled), 'note' => 'Corporate', 'tone' => 'text-cap-blue'],
        ];

        // 2. Needs your attention: each item belongs to the team that must act.
        $attention = collect();

        foreach ($unowned->filter(fn ($sponsor) => $sponsor->finalized_at !== null && $sponsor->finalized_at->lte(now()->subDays(2))) as $sponsor) {
            $days = (int) $sponsor->finalized_at->diffInDays(now(), true);
            $attention->push(['team' => 'Admin', 'title' => $sponsor->organization_name.' unclaimed for '.$days.' days', 'sub' => 'No Admin member has taken it', 'href' => route('coordinator.assign'), 'link' => 'Assign']);
        }

        foreach ($noCrew as $sponsor) {
            $first = $sponsor->eventDays->min('event_date');
            $attention->push(['team' => 'Provision', 'title' => $sponsor->organization_name.' has no setup crew', 'sub' => 'Provision · event day '.($first?->format('j M') ?? 'not set'), 'href' => route('coordinator.assign'), 'link' => 'Assign']);
        }

        foreach ($sponsors->reject(fn ($sponsor) => in_array($sponsor->stage, [Stage::Completed, Stage::Cancelled], true)) as $sponsor) {
            foreach ($sponsor->approvals as $approval) {
                if (! in_array($approval->office, [Office::StudentAffairs->value, Office::OpsManagement->value], true)) {
                    continue;
                }
                $office = $approval->office === Office::OpsManagement->value ? 'O&M' : 'Student Affairs';

                // A rejection needs Corporate to fix the details before Admin applies again.
                if ($approval->status === 'rejected') {
                    $attention->push(['team' => 'Corporate', 'title' => $sponsor->organization_name.': '.$office.' rejected', 'sub' => $approval->remarks ? 'Reason: '.$approval->remarks : 'No reason was recorded', 'href' => route('admin.sponsors.show', $sponsor), 'link' => 'Open']);
                }
                // An application still waiting after 4 days needs a follow-up from Admin.
                if ($approval->status === 'submitted' && $approval->submitted_on !== null && $approval->submitted_on->lte(today()->subDays(4))) {
                    $attention->push(['team' => 'Admin', 'title' => $sponsor->organization_name.': '.$office.' has waited '.(int) $approval->submitted_on->diffInDays(today(), true).' days', 'sub' => 'Submitted '.$approval->submitted_on->format('j M'), 'href' => route('admin.sponsors.show', $sponsor), 'link' => 'Open']);
                }
            }
        }

        // 3. Teams this week: a short line and a chip for each team.
        $planned = $sponsors->filter(fn ($sponsor) => in_array($sponsor->stage, [Stage::Logistics, Stage::Ready, Stage::OnCampus], true));
        $days = $planned->flatMap(fn ($sponsor) => $sponsor->eventDays);
        $pending = $sponsors->flatMap(fn ($sponsor) => $sponsor->approvals)
            ->filter(fn ($approval) => $approval->status === 'submitted' && $approval->office !== Office::GatePass->value)->count();

        $teams = [
            ['initial' => 'C', 'name' => 'Corporate', 'text' => $sponsors->filter(fn ($sponsor) => $sponsor->finalized_at?->isSameMonth(now()))->count().' secured this month · '.$inStage(Stage::Negotiation).' in negotiation'],
            ['initial' => 'A', 'name' => 'Admin', 'text' => $unowned->count().' unclaimed · '.$pending.' approvals pending'],
            ['initial' => 'P', 'name' => 'Provision', 'text' => $days->whereNotNull('location')->count().' of '.$days->count().' spots chosen · '.$noCrew->count().' crew missing'],
        ];
        foreach ($teams as $index => $team) {
            $teams[$index]['needsHelp'] = $attention->where('team', $team['name'])->isNotEmpty();
        }

        return [
            'sponsorCount' => $sponsors->count(),
            'pipeline' => $pipeline,
            'attentionCount' => $attention->count(),
            'attention' => $attention->take(6),
            'teams' => $teams,
            'activity' => ActivityLog::with(['user', 'sponsor'])->latest('id')->take(8)->get(),
        ];
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-3xl font-bold">CAP Force overview</h1>
                <p class="mt-1 text-sm text-slate-600">{{ now()->format('l j F Y') }} · {{ $sponsorCount }} sponsors this season</p>
            </div>
            <a href="{{ route('coordinator.assign') }}" wire:navigate class="rounded-lg bg-cap-blue px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700">Assign tasks</a>
        </header>

        {{-- Block 1: the pipeline --}}
        <section class="rounded-xl border border-slate-200 bg-white p-5">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="font-bold">Pipeline</h2><span class="text-xs text-slate-500">number of sponsors at each step</span></div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                @foreach ($pipeline as $tile)
                    <article class="rounded-xl border border-slate-200 p-4">
                        <p class="text-xs font-semibold text-slate-600">{{ $tile['label'] }}</p>
                        <p class="mt-1 text-3xl font-bold">{{ $tile['count'] }}</p>
                        <p class="mt-1 text-xs font-semibold {{ $tile['tone'] }}">{{ $tile['note'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        <div class="grid items-start gap-5 xl:grid-cols-2">
            {{-- Block 2: what needs the Coordinator's attention --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">Needs your attention</h2><span class="text-sm text-slate-500">{{ $attentionCount }}</span></div>
                <div class="divide-y divide-slate-100">
                    @forelse ($attention as $item)
                        <div class="flex items-center justify-between gap-3 py-3 first:pt-1">
                            <div class="flex items-center gap-3">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-sm font-bold text-amber-700">!</span>
                                <div><p class="text-sm font-semibold">{{ $item['title'] }}</p><p class="text-xs text-slate-600">{{ $item['sub'] }}</p></div>
                            </div>
                            <a href="{{ $item['href'] }}" wire:navigate class="shrink-0 rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-cap-blue">{{ $item['link'] }}</a>
                        </div>
                    @empty
                        <p class="py-3 text-sm text-slate-500">Nothing needs your attention right now.</p>
                    @endforelse
                </div>
                @if ($attentionCount > $attention->count())
                    <p class="mt-2 text-xs text-slate-500">{{ $attentionCount - $attention->count() }} more not shown.</p>
                @endif
                <a href="{{ route('coordinator.booths') }}" wire:navigate class="mt-3 inline-block text-xs font-semibold text-cap-blue">See all booths</a>
            </section>

            {{-- Block 3: how each team is doing --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 font-bold">Teams this week</h2>
                <div class="divide-y divide-slate-100">
                    @foreach ($teams as $team)
                        <div class="flex items-center justify-between gap-3 py-3 first:pt-1">
                            <div class="flex items-center gap-3">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-sm font-bold text-blue-800">{{ $team['initial'] }}</span>
                                <div><p class="text-sm font-semibold">{{ $team['name'] }}</p><p class="text-xs text-slate-600">{{ $team['text'] }}</p></div>
                            </div>
                            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-semibold {{ $team['needsHelp'] ? 'bg-amber-100 text-amber-800' : 'bg-teal-100 text-teal-800' }}">{{ $team['needsHelp'] ? 'Needs help' : 'On track' }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        {{-- Block 4: recent activity (a blocked attempt shows in red: this is where the Proxy shows) --}}
        <section class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="mb-3 font-bold">Recent activity</h2>
            <div class="divide-y divide-slate-100">
                @forelse ($activity as $entry)
                    @php $blocked = $entry->action === 'access_denied'; @endphp
                    <div class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm {{ $blocked ? 'text-red-700' : '' }}">
                        <p>
                            <strong>{{ $entry->user?->name ?? 'System' }}</strong>
                            {{ str_replace('_', ' ', $entry->action) }}@if ($blocked) <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">blocked</span>@endif
                            @if ($entry->sponsor) · {{ $entry->sponsor->organization_name }}@endif
                            @if ($entry->details) <span class="{{ $blocked ? 'text-red-600' : 'text-slate-500' }}">({{ $entry->details }})</span>@endif
                        </p>
                        <span class="text-xs {{ $blocked ? 'text-red-600' : 'text-slate-500' }}">{{ $entry->created_at->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="py-2 text-sm text-slate-500">Nothing has happened yet.</p>
                @endforelse
            </div>
        </section>
    </div>
</main>
