<?php

use App\Enums\Office;
use App\Enums\Team;
use App\Models\Sponsor;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Sponsor $sponsor;
    public string $reference = '';
    public string $rejectionReason = '';
    public string $errorMessage = '';

    /** Load this sponsor and its approval workflow. */
    public function mount(Sponsor $sponsor): void
    {
        $this->sponsor = $sponsor;
    }

    /** Claim the sponsor through the guarded Admin service. */
    public function claim(): void
    {
        $this->runAction(fn () => Services::approvals()->claimSponsor($this->sponsor->id, Actor::fromUser(auth()->user())));
    }

    /** Submit an application to one office. */
    public function submit(string $office): void
    {
        $this->runAction(fn () => Services::approvals()->submitApproval($this->sponsor->id, Office::from($office), $this->reference ?: null, Actor::fromUser(auth()->user())));
        $this->reference = '';
    }

    /** Record an office's approval or rejection. */
    public function decide(string $office, bool $approved): void
    {
        $this->runAction(fn () => Services::approvals()->decideApproval($this->sponsor->id, Office::from($office), $approved, $approved ? null : ($this->rejectionReason ?: null), Actor::fromUser(auth()->user())));
        $this->rejectionReason = '';
    }

    /** Record an entry or exit pass for one event day. */
    public function issuePass(int $eventDayId, string $kind): void
    {
        $this->runAction(fn () => Services::approvals()->markGatePass($this->sponsor->id, $eventDayId, $kind, Actor::fromUser(auth()->user())));
    }

    /** Run a service action and show domain or access errors on the page. */
    private function runAction(Closure $action): void
    {
        $this->errorMessage = '';

        try {
            $action();
            $this->sponsor->refresh();
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Load the current sponsor relationships and determine the logged-in member's access. */
    public function with(): array
    {
        $this->sponsor->load(['approvals', 'eventDays', 'representatives', 'assignments.user', 'assignments.assignedBy']);
        $owner = $this->sponsor->assignments->first(fn ($assignment) => $assignment->team === 'admin' && $assignment->duty === 'owner');
        $isOwner = $owner && (int) $owner->user_id === auth()->id();
        $canAct = $isOwner || auth()->user()->team === Team::Coordinator;
        $corporateMember = $this->sponsor->activityLogs()->where('action', 'sponsor_created')->with('user')->latest()->first()?->user;
        $provisionAssignment = $this->sponsor->assignments->first(fn ($assignment) => $assignment->team === Team::Provision->value);

        return [
            'owner' => $owner,
            'canAct' => $canAct,
            'studentApproval' => $this->sponsor->approvals->firstWhere('office', Office::StudentAffairs->value),
            'opsApproval' => $this->sponsor->approvals->firstWhere('office', Office::OpsManagement->value),
            'gateApproval' => $this->sponsor->approvals->firstWhere('office', Office::GatePass->value),
            'corporateMember' => $corporateMember,
            'provisionMember' => $provisionAssignment?->user,
        ];
    }
}; ?>

<div style="background:#eaf0fa;color:#172033;min-height:100vh" class="-m-6 p-6 md:-m-8 md:p-8">
<div class="mx-auto grid w-full max-w-7xl gap-4 lg:grid-cols-[minmax(0,1.55fr)_minmax(19rem,0.95fr)]">
    <header class="lg:col-span-2">
            <h1 class="text-2xl font-bold">{{ $sponsor->organization_name }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $sponsor->type }} · {{ $sponsor->eventDays->pluck('event_date')->map(fn ($date) => \Illuminate\Support\Carbon::parse($date)->format('j M'))->join(', ') ?: 'Dates not set' }} · Owner: {{ $owner?->user?->name ?? 'Unclaimed' }}</p>
            @if (! $owner)
                <button wire:click="claim" style="background:#2457e6;color:#fff" class="mt-3 rounded-lg px-4 py-2 text-sm font-semibold">Take responsibility</button>
            @endif
    </header>

    <main class="space-y-3">
        @if ($errorMessage !== '')<div style="background:#fef2f2;color:#991b1b" class="rounded-lg border border-red-200 p-4 text-sm">{{ $errorMessage }}</div>@endif

        <section style="background:#fff;color:#172033" class="rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-start gap-3"><span style="background:#0f766e;color:#fff" class="flex size-9 shrink-0 items-center justify-center rounded-full font-bold">{{ $studentApproval?->status === 'approved' ? '✓' : '1' }}</span><div class="min-w-0 flex-1"><h2 class="text-base font-bold">Student Affairs approval</h2>
            <p class="mt-1 text-xs text-slate-600">Status: {{ ucfirst($studentApproval?->status ?? 'missing') }}</p>
            @if ($studentApproval?->status === 'approved')
                <p class="mt-3 text-sm text-teal-800">Approved {{ $studentApproval->decided_on?->format('j M Y') }}. Provision has been told they can start planning.</p>
            @elseif ($studentApproval?->status === 'rejected')
                <p class="mt-3 text-sm text-red-700">{{ $studentApproval->remarks ?: 'No reason was provided.' }}</p>
                @if ($canAct)<button wire:click="submit('{{ Office::StudentAffairs->value }}')" class="mt-3 rounded-lg bg-cap-blue px-4 py-2 text-sm font-semibold text-white">Submit again</button>@endif
            @elseif ($studentApproval?->status === 'submitted')
                @if ($canAct)<textarea wire:model="rejectionReason" placeholder="Reason if rejected" class="mt-3 w-full rounded-lg border-zinc-300"></textarea><div class="mt-3 flex gap-2"><button wire:click="decide('{{ Office::StudentAffairs->value }}', true)" style="background-color:#16a34a;color:#fff" class="rounded-lg px-4 py-2 text-sm font-semibold">Mark approved</button><button wire:click="decide('{{ Office::StudentAffairs->value }}', false)" style="background-color:#dc2626;color:#fff" class="rounded-lg px-4 py-2 text-sm font-semibold">Rejected</button></div>@endif
            @elseif ($canAct)
                <input wire:model="reference" placeholder="Reference (optional)" class="mt-3 w-full rounded-lg border-zinc-300 sm:max-w-sm">
                <button wire:click="submit('{{ Office::StudentAffairs->value }}')" class="mt-3 rounded-lg bg-cap-blue px-4 py-2 text-sm font-semibold text-white">Mark submitted</button>
            @endif
            </div></div>
        </section>

        <section style="background:#fff;color:#172033" class="rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-start gap-3"><span style="{{ $studentApproval?->status === 'approved' ? 'background:#f59e0b;color:#fff' : 'background:#fff;color:#172033;border:2px solid #cbd5e1' }}" class="flex size-9 shrink-0 items-center justify-center rounded-full font-bold">2</span><div class="min-w-0 flex-1"><h2 class="text-base font-bold">Operations &amp; Management: electronics and special approvals</h2>
            @if ($studentApproval?->status !== 'approved')<p class="mt-2 text-sm">🔒 Opens after Student Affairs approves.</p>@endif
            <p class="mt-2 text-sm">Asking for: {{ collect([$sponsor->items, $sponsor->requires_electricity ? 'Electricity required' : null, $sponsor->setup_needs])->filter()->join(' · ') ?: 'No special requirements' }}</p>
            @if ($studentApproval?->status === 'approved')
                <p class="mt-2 text-sm">Status: {{ ucfirst($opsApproval?->status ?? 'missing') }}</p>
                @if ($opsApproval?->status === 'approved')<p class="mt-2 text-sm text-teal-800">Approved {{ $opsApproval->decided_on?->format('j M Y') }}</p>
                @elseif ($opsApproval?->status === 'submitted' && $canAct)<textarea wire:model="rejectionReason" placeholder="Reason if rejected" class="mt-3 w-full rounded-lg border-zinc-300"></textarea><div class="mt-3 flex gap-2"><button wire:click="decide('{{ Office::OpsManagement->value }}', true)" style="background-color:#16a34a;color:#fff" class="rounded-lg px-4 py-2 text-sm font-semibold">Mark approved</button><button wire:click="decide('{{ Office::OpsManagement->value }}', false)" style="background-color:#dc2626;color:#fff" class="rounded-lg px-4 py-2 text-sm font-semibold">Rejected</button></div>
                @elseif ($canAct)<input wire:model="reference" placeholder="Reference (optional)" class="mt-3 w-full rounded-lg border-zinc-300 sm:max-w-sm"><button wire:click="submit('{{ Office::OpsManagement->value }}')" class="mt-3 rounded-lg bg-cap-blue px-4 py-2 text-sm font-semibold text-white">{{ $opsApproval?->status === 'rejected' ? 'Submit again' : 'Mark submitted' }}</button>@endif
            @endif
            </div></div>
        </section>

        <section style="background:#fff;color:#172033" class="rounded-xl border border-slate-200 p-4 shadow-sm">
            <div class="flex items-start gap-3"><span style="{{ $opsApproval?->status === 'approved' ? 'background:#f59e0b;color:#fff' : 'background:#fff;color:#172033;border:2px solid #cbd5e1' }}" class="flex size-9 shrink-0 items-center justify-center rounded-full font-bold">3</span><div class="min-w-0 flex-1"><h2 class="text-base font-bold">Gate passes from the Security Office</h2>
            @if ($opsApproval?->status !== 'approved')<p class="mt-2 text-sm">🔒 Gate passes unlock after Operations &amp; Management approves.</p>@else
                <div class="mt-4 divide-y divide-zinc-200">@foreach ($sponsor->eventDays as $day)<div class="flex flex-wrap items-center justify-between gap-3 py-3"><span class="font-medium">{{ $day->event_date->format('j M Y') }}</span><div class="flex gap-2">@foreach (['entry' => $day->entry_pass, 'exit' => $day->exit_pass] as $kind => $issued) @if ($issued)<span class="rounded-full bg-teal-100 px-3 py-1 text-xs font-bold text-teal-800">{{ ucfirst($kind) }} Issued</span>@elseif ($canAct)<button wire:click="issuePass({{ $day->id }}, '{{ $kind }}')" class="rounded-lg bg-cap-blue px-3 py-2 text-xs font-semibold text-white">Mark {{ $kind }} pass issued</button>@endif @endforeach</div></div>@endforeach</div>
            @endif
            </div></div>
        </section>
    </main>

    <aside style="background:#fff;color:#172033" class="h-fit rounded-xl border border-slate-200 p-4 shadow-sm">
        <div class="flex items-baseline justify-between gap-2"><h2 class="text-sm font-bold">For the applications</h2><span class="text-xs text-slate-600">from Corporate</span></div>
        <h3 class="mt-3 text-xs text-slate-600">People coming (for gate passes)</h3>
        @forelse ($sponsor->representatives as $representative)<p class="mt-1 text-xs leading-5">{{ $representative->name }} · {{ $representative->phone ?: 'No phone' }}</p>@empty<p class="mt-1 text-xs text-slate-500">No representatives listed.</p>@endforelse
        <h3 class="mt-3 text-xs text-slate-600">Items they bring</h3>
        @php($items = collect(preg_split('/\r\n|\r|\n|,/', $sponsor->items ?? ''))->map(fn ($item) => trim($item))->filter())
        @forelse ($items as $item)<p class="mt-1 text-xs leading-5">{{ $item }}</p>@empty<p class="mt-1 text-xs">None listed</p>@endforelse
        <h3 class="mt-3 text-xs text-slate-600">Needs electricity</h3>
        <p class="text-xs font-semibold">{{ $sponsor->requires_electricity ? 'Yes' : 'No' }}{{ $sponsor->requires_electricity && $sponsor->setup_needs ? ', '.$sponsor->setup_needs : '' }}</p>
        <div style="border-color:#cbd5e1" class="mt-3 border-t pt-3">
            <h3 class="text-xs text-slate-600">Team</h3>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach ([['user' => $corporateMember, 'team' => 'Corporate'], ['user' => $provisionMember, 'team' => 'Provision']] as $member)
                    @if ($member['user'])
                        <span style="border-color:#dbe3f0;background:#fff;color:#172033" class="inline-flex items-center gap-1.5 rounded-full border px-2 py-1 text-[11px] font-medium"><span style="background:#e3ebff;color:#2457e6" class="flex size-6 items-center justify-center rounded-full text-[9px] font-bold">{{ $member['user']->initials() }}</span>{{ $member['user']->name }} · {{ $member['team'] }}</span>
                    @else
                        <span style="border-color:#dbe3f0;color:#64748b" class="inline-flex items-center rounded-full border px-2 py-1 text-[11px]">{{ $member['team'] }} · Not assigned</span>
                    @endif
                @endforeach
            </div>
        </div>
    </aside>
</div></div>
