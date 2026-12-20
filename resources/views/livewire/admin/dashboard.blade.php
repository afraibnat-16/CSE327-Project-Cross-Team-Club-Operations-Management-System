<?php

use App\Enums\Office;
use App\Enums\Team;
use App\Models\Notice;
use App\Models\Sponsor;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $errorMessage = '';

    /** Mark an Admin notice as read through the permission-checking service. */
    public function markAsRead(int $noticeId): void
    {
        $this->errorMessage = '';

        try {
            Services::approvals()->markNoticeAsRead($noticeId, Actor::fromUser(auth()->user()));
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Load the Admin member's sponsors and the items that need attention. */
    public function with(): array
    {
        $userId = auth()->id();
        $ownedSponsors = Sponsor::query()
            ->whereHas('assignments', fn ($query) => $query->where('team', Team::Admin->value)->where('duty', 'owner')->where('user_id', $userId))
            ->with(['approvals', 'eventDays', 'assignments.user'])
            ->orderBy('organization_name')
            ->get();

        $unclaimed = Sponsor::query()
            ->where('deal_status', 'finalized')
            ->whereDoesntHave('assignments', fn ($query) => $query->where('team', Team::Admin->value)->where('duty', 'owner'))
            ->orderBy('organization_name')
            ->get();

        $gateDaysDue = $ownedSponsors->flatMap(function (Sponsor $sponsor) {
            $opsApproved = $sponsor->approvals->firstWhere('office', Office::OpsManagement->value)?->status === 'approved';

            if (! $opsApproved) {
                return [];
            }

            return $sponsor->eventDays
                ->filter(fn ($day) => $day->event_date->betweenIncluded(today(), today()->addDays(7)) && (! $day->entry_pass || ! $day->exit_pass))
                ->map(fn ($day) => ['sponsor' => $sponsor, 'day' => $day]);
        });

        $overdueApprovals = $ownedSponsors->flatMap(fn (Sponsor $sponsor) => $sponsor->approvals
            ->filter(fn ($approval) => in_array($approval->office, [Office::StudentAffairs->value, Office::OpsManagement->value], true)
                && $approval->status === 'submitted'
                && $approval->submitted_on?->lte(today()->subDays(2)))
            ->map(fn ($approval) => ['sponsor' => $sponsor, 'approval' => $approval]));

        return [
            'unclaimed' => $unclaimed,
            'ownedSponsors' => $ownedSponsors,
            'fullyApprovedCount' => $ownedSponsors->filter(fn (Sponsor $sponsor) => $sponsor->approvals->count() === 3
                && $sponsor->approvals->every(fn ($approval) => $approval->status === 'approved'))->count(),
            'studentAffairsPending' => $ownedSponsors->sum(fn (Sponsor $sponsor) => $sponsor->approvals->where('office', Office::StudentAffairs->value)->where('status', 'submitted')->count()),
            'opsPending' => $ownedSponsors->sum(fn (Sponsor $sponsor) => $sponsor->approvals->where('office', Office::OpsManagement->value)->where('status', 'submitted')->count()),
            'gateDaysDue' => $gateDaysDue,
            'overdueApprovals' => $overdueApprovals,
            'notices' => Notice::where('team', Team::Admin->value)->whereNull('read_at')->latest()->take(6)->get(),
        ];
    }

    /** Get one office's approval status for the progress indicators. */
    private function statusFor(Sponsor $sponsor, Office $office): string
    {
        return $sponsor->approvals->firstWhere('office', $office->value)?->status ?? 'pending';
    }

    /** Choose the progress marker colour or lock for one workflow step. */
    private function stepStyle(string $status, bool $locked = false): string
    {
        if ($locked) {
            return 'border-slate-300 bg-white text-slate-400';
        }

        return $status === 'approved'
            ? 'border-teal-700 bg-teal-700 text-white'
            : 'border-amber-500 bg-amber-50 text-amber-700';
    }

    /** Describe the next action for this sponsor's approvals and passes. */
    private function nextStep(Sponsor $sponsor): string
    {
        $studentAffairs = $this->statusFor($sponsor, Office::StudentAffairs);
        $ops = $this->statusFor($sponsor, Office::OpsManagement);
        $gate = $this->statusFor($sponsor, Office::GatePass);

        if ($studentAffairs !== 'approved') {
            return $studentAffairs === 'submitted' ? 'Student Affairs reply due' : 'Submit to Student Affairs';
        }
        if ($ops !== 'approved') {
            return $ops === 'submitted' ? 'Follow up with O&M office' : 'Submit to O&M';
        }

        return $gate === 'approved' ? 'All done' : 'Collect gate passes';
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        <header>
            <h1 class="text-3xl font-bold">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ auth()->user()->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ now()->format('l j F Y') }} · Sponsor approvals and gate passes</p>
        </header>

        @if ($errorMessage !== '')
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errorMessage }}</div>
        @endif

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl border border-slate-200 bg-cap-blue p-5 text-white">
                <p class="text-sm font-medium">Waiting to be claimed</p><p class="mt-2 text-3xl font-bold">{{ $unclaimed->count() }}</p><p class="mt-2 text-sm">finalized by Corporate</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">My sponsors</p><p class="mt-2 text-3xl font-bold">{{ $ownedSponsors->count() }}</p><p class="mt-2 text-sm text-slate-600">{{ $fullyApprovedCount }} fully approved</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">Approvals pending</p><p class="mt-2 text-3xl font-bold text-amber-700">{{ $studentAffairsPending + $opsPending }}</p><p class="mt-2 text-sm text-slate-600">Student Affairs {{ $studentAffairsPending }} · O&amp;M {{ $opsPending }}</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">Gate passes due this week</p><p class="mt-2 text-3xl font-bold">{{ $gateDaysDue->count() }}</p><p class="mt-2 text-sm text-slate-600">for event days in the next 7 days</p>
            </article>
        </section>

        <div class="grid items-start gap-5 xl:grid-cols-[1.2fr_0.8fr]">
            <section id="my-sponsors" class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="font-bold">My sponsors</h2><span class="text-xs text-slate-500">1 Student Affairs · 2 O&amp;M · 3 Gate pass</span></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[610px] border-collapse text-left text-sm">
                        <thead><tr class="border-b border-slate-200 text-xs font-semibold text-slate-500"><th class="px-2 py-3">Sponsor</th><th class="px-2 py-3">Event days</th><th class="px-2 py-3">Progress</th><th class="px-2 py-3">Next step</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($ownedSponsors as $sponsor)
                                @php
                                    $studentAffairs = $this->statusFor($sponsor, \App\Enums\Office::StudentAffairs);
                                    $ops = $this->statusFor($sponsor, \App\Enums\Office::OpsManagement);
                                    $gate = $this->statusFor($sponsor, \App\Enums\Office::GatePass);
                                    $firstDay = $sponsor->eventDays->min('event_date');
                                    $lastDay = $sponsor->eventDays->max('event_date');
                                    $opsLocked = $studentAffairs !== 'approved';
                                    $gateLocked = $ops !== 'approved';
                                    $passesIssued = $sponsor->eventDays->isNotEmpty() && $sponsor->eventDays->every(fn ($day) => $day->entry_pass && $day->exit_pass);
                                @endphp
                                <tr>
                                    <td class="px-2 py-4"><a href="{{ route('admin.sponsors.show', $sponsor) }}" wire:navigate class="font-semibold text-slate-900 hover:text-cap-blue">{{ $sponsor->organization_name }}</a></td>
                                    <td class="whitespace-nowrap px-2 py-4 text-slate-600">@if ($firstDay && $lastDay){{ $firstDay->format('j M') }}@if ($firstDay->ne($lastDay)) to {{ $lastDay->format('j M') }}@endif @else — @endif</td>
                                    <td class="px-2 py-4"><div class="flex gap-2">
                                        <span title="1. Student Affairs: {{ $studentAffairs }}" style="{{ $studentAffairs === 'approved' ? 'background-color:#0f766e;border-color:#0f766e;color:#fff' : 'background-color:#fef3c7;border-color:#f59e0b;color:#b45309' }}" class="flex size-10 items-center justify-center rounded-full border-2 text-base font-bold">{{ $studentAffairs === 'approved' ? '✓' : '…' }}</span>
                                        <span title="2. Operations &amp; Management: {{ $ops }}" style="{{ $opsLocked ? 'background-color:#fff;border-color:#cbd5e1;color:#94a3b8' : ($ops === 'approved' ? 'background-color:#0f766e;border-color:#0f766e;color:#fff' : 'background-color:#fef3c7;border-color:#f59e0b;color:#b45309') }}" class="flex size-10 items-center justify-center rounded-full border-2 text-base font-bold">{{ $opsLocked ? '2' : ($ops === 'approved' ? '✓' : '…') }}</span>
                                        <span title="3. Gate pass: {{ $gate }}" style="{{ $gateLocked ? 'background-color:#fff;border-color:#cbd5e1;color:#94a3b8' : (($gate === 'approved' || $passesIssued) ? 'background-color:#0f766e;border-color:#0f766e;color:#fff' : 'background-color:#fef3c7;border-color:#f59e0b;color:#b45309') }}" class="flex size-10 items-center justify-center rounded-full border-2 text-base font-bold">{{ $gateLocked ? '3' : (($gate === 'approved' || $passesIssued) ? '✓' : '…') }}</span>
                                    </div></td>
                                    <td class="px-2 py-4 text-slate-700">{{ $this->nextStep($sponsor) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-2 py-8 text-center text-slate-500">No sponsors are assigned to you yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 font-bold">Needs action</h2>
                <div class="divide-y divide-slate-100">
                    <div class="flex items-start justify-between gap-3 py-3 first:pt-1">
                        <div><p class="text-sm font-semibold">{{ $unclaimed->count() }} sponsors waiting to be claimed</p><p class="mt-1 text-xs text-slate-600">{{ $unclaimed->take(4)->pluck('organization_name')->join(', ') ?: 'No sponsors waiting' }}</p></div>
                        <a href="{{ route('admin.pool') }}" wire:navigate class="shrink-0 rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-cap-blue">Open pool</a>
                    </div>
                    @foreach ($overdueApprovals as $item)
                        <div class="py-3"><p class="text-sm font-semibold">{{ $item['approval']->office === \App\Enums\Office::OpsManagement->value ? 'O&M' : 'Student Affairs' }} reply overdue</p><p class="mt-1 text-xs text-slate-600">{{ $item['sponsor']->organization_name }}, submitted {{ $item['approval']->submitted_on?->format('j M') }}</p></div>
                    @endforeach
                    @if ($gateDaysDue->isNotEmpty())
                        <div class="py-3"><p class="text-sm font-semibold">Gate passes due this week</p><p class="mt-1 text-xs text-slate-600">{{ $gateDaysDue->pluck('sponsor.organization_name')->unique()->join(', ') }}</p></div>
                    @endif
                    @forelse ($notices as $notice)
                        <div class="flex items-start justify-between gap-3 py-3">
                            <div><p class="text-sm">{{ $notice->message }}</p>@if ($notice->sponsor_id)<a href="{{ route('admin.sponsors.show', $notice->sponsor_id) }}" wire:navigate class="mt-1 inline-block text-xs font-semibold text-cap-blue">View sponsor</a>@endif</div>
                            <button type="button" wire:click="markAsRead({{ $notice->id }})" class="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:bg-slate-50">Mark as read</button>
                        </div>
                    @empty
                        <p class="py-3 text-sm text-slate-500">No unread notices.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</main>
