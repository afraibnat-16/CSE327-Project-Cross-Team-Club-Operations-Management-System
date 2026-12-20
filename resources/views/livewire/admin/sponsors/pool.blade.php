<?php

use App\Enums\Team;
use App\Models\ActivityLog;
use App\Models\Assignment;
use App\Models\Sponsor;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $tab = 'unclaimed';

    public string $errorMessage = '';

    /** Claim an unowned finalized sponsor through the guarded service. */
    public function claim(int $sponsorId): void
    {
        $this->errorMessage = '';

        try {
            Services::approvals()->claimSponsor($sponsorId, Actor::fromUser(auth()->user()));
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Load sponsors for the selected tab and the eight latest Admin claims. */
    public function with(): array
    {
        $user = auth()->user();
        $base = Sponsor::query()
            ->where('deal_status', 'finalized')
            ->with(['eventDays' => fn ($query) => $query->orderBy('event_date'), 'representatives', 'assignments' => fn ($query) => $query->where('team', 'admin')->where('duty', 'owner')->with(['user', 'assignedBy'])]);

        $unclaimedCount = (clone $base)->whereDoesntHave('assignments', fn ($query) => $query->where('team', 'admin')->where('duty', 'owner'))->count();
        $claimedByMeCount = (clone $base)->whereHas('assignments', fn ($query) => $query->where('team', 'admin')->where('duty', 'owner')->where('user_id', $user->id))->count();
        $allCount = (clone $base)->whereHas('assignments', fn ($query) => $query->where('team', 'admin')->where('duty', 'owner'))->count();

        $sponsors = match ($this->tab) {
            'mine' => (clone $base)->whereHas('assignments', fn ($query) => $query->where('team', 'admin')->where('duty', 'owner')->where('user_id', $user->id)),
            'all' => (clone $base)->whereHas('assignments', fn ($query) => $query->where('team', 'admin')->where('duty', 'owner')),
            default => (clone $base)->whereDoesntHave('assignments', fn ($query) => $query->where('team', 'admin')->where('duty', 'owner')),
        };

        $recentClaims = Assignment::query()->where('team', 'admin')->where('duty', 'owner')->with(['sponsor', 'user', 'assignedBy'])->latest('claimed_at')->take(8)->get();

        return [
            'sponsors' => $sponsors->orderBy('organization_name')->get(),
            'unclaimedCount' => $unclaimedCount,
            'claimedByMeCount' => $claimedByMeCount,
            'allCount' => $allCount,
            'recentClaims' => $recentClaims,
        ];
    }

    /** Find who finalized this sponsor from its history, or its creator as a fallback. */
    private function finalizer(Sponsor $sponsor): string
    {
        $log = ActivityLog::query()->where('sponsor_id', $sponsor->id)->where('action', 'deal_finalized')->with('user')->latest()->first();

        return $log?->user?->name ?? 'Corporate team';
    }

    /** Show the sponsor's event dates as a short range. */
    private function eventRange(Sponsor $sponsor): string
    {
        $dates = $sponsor->eventDays->pluck('event_date')->filter();

        if ($dates->isEmpty()) {
            return 'Dates not set';
        }

        $first = Carbon::parse($dates->first());
        $last = Carbon::parse($dates->last());

        return $first->isSameDay($last) ? $first->format('j M') : $first->format('j').' to '.$last->format('j M');
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl flex-col gap-6 bg-slate-50 p-6 text-slate-900">
    <div>
        <p class="text-sm font-semibold uppercase tracking-wide text-cap-blue">Admin workspace</p>
        <h1 class="mt-1 text-3xl font-bold text-cap-navy">Sponsor pool</h1>
        <p class="mt-2 text-sm text-zinc-600">Review finalized sponsors and take responsibility for their approvals.</p>
    </div>

    @if ($errorMessage !== '')
        <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errorMessage }}</div>
    @endif

    <div class="flex flex-wrap gap-2 border-b border-zinc-200 pb-3">
        <button wire:click="$set('tab', 'unclaimed')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === 'unclaimed' ? 'bg-cap-navy text-white' : 'bg-zinc-100 text-zinc-700' }}">Unclaimed <span class="ml-1">{{ $unclaimedCount }}</span></button>
        <button wire:click="$set('tab', 'mine')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === 'mine' ? 'bg-cap-navy text-white' : 'bg-zinc-100 text-zinc-700' }}">Claimed by me <span class="ml-1">{{ $claimedByMeCount }}</span></button>
        <button wire:click="$set('tab', 'all')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === 'all' ? 'bg-cap-navy text-white' : 'bg-zinc-100 text-zinc-700' }}">All Admin sponsors <span class="ml-1">{{ $allCount }}</span></button>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($sponsors as $sponsor)
            @php($owner = $sponsor->assignments->first())
            <article class="rounded-xl border border-zinc-200 bg-white p-5 text-black shadow-sm">
                <h2 class="text-lg font-bold text-black">{{ $sponsor->organization_name }}</h2>
                <p class="mt-1 text-sm text-zinc-600">Finalized on {{ $sponsor->finalized_at?->format('j M Y') ?? 'date unavailable' }} by {{ $this->finalizer($sponsor) }}</p>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="font-semibold text-zinc-700">Event days</dt><dd class="mt-1 text-zinc-600">{{ $this->eventRange($sponsor) }}</dd></div>
                    <div><dt class="font-semibold text-zinc-700">People coming</dt><dd class="mt-1 text-zinc-600">{{ $sponsor->representatives->count() }}</dd></div>
                    <div class="sm:col-span-2"><dt class="font-semibold text-zinc-700">Special approvals</dt><dd class="mt-1 whitespace-pre-line text-zinc-600">{{ collect([$sponsor->requires_electricity ? 'Electricity required' : null, $sponsor->setup_needs])->filter()->join(' · ') ?: 'None' }}</dd></div>
                </dl>
                <div class="mt-5 flex flex-wrap gap-2">
                    @if (! $owner)
                        <button wire:click="claim({{ $sponsor->id }})" class="rounded-lg bg-cap-blue px-4 py-2 text-sm font-semibold text-white">Take responsibility</button>
                    @endif
                    <a href="{{ route('admin.sponsors.show', $sponsor) }}" class="rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-black" wire:navigate>View details</a>
                </div>
            </article>
        @empty
            <p class="rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-600">No sponsors in this tab.</p>
        @endforelse
    </div>

    <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white">
        <div class="border-b border-zinc-200 px-5 py-4"><h2 class="font-bold text-cap-navy">Recently claimed by the Admin team</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-zinc-50 text-xs uppercase text-zinc-500"><tr><th class="px-5 py-3">Sponsor</th><th class="px-5 py-3">Owner</th><th class="px-5 py-3">How</th><th class="px-5 py-3">Claimed</th></tr></thead>
                <tbody class="divide-y divide-zinc-100">
                    @forelse ($recentClaims as $claim)
                        <tr><td class="px-5 py-3 font-medium text-cap-navy">{{ $claim->sponsor?->organization_name ?? 'Sponsor removed' }}</td><td class="px-5 py-3">{{ $claim->user?->name ?? 'Member removed' }}</td><td class="px-5 py-3">{{ $claim->how === 'assigned' ? 'Assigned by '.($claim->assignedBy?->name ?? 'Coordinator') : 'Self-claimed' }}</td><td class="px-5 py-3">{{ $claim->claimed_at?->format('j M Y') ?? '—' }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-6 text-center text-zinc-500">No sponsors have been claimed yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
