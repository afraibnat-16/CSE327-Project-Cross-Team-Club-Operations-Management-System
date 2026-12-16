<?php

use App\Models\Sponsor;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    // Return sponsors matching the live search and status controls.
    public function with(): array
    {
        $sponsors = Sponsor::query()
            ->with('eventDays')
            ->when($this->search !== '', fn ($query) => $query->where('organization_name', 'like', '%'.$this->search.'%'))
            ->when(in_array($this->status, ['negotiating', 'finalized', 'cancelled'], true), fn ($query) => $query->where('deal_status', $this->status))
            ->orderBy('organization_name')
            ->paginate(10);

        return ['sponsors' => $sponsors];
    }

    // Start at the first page when the filters change.
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-cap-blue">Corporate workspace</p>
                <h1 class="mt-1 text-3xl font-bold">Sponsors</h1>
                <p class="mt-1 text-sm text-slate-600">Deal status is set by Corporate. The current stage updates as other teams work.</p>
            </div>
            <a href="{{ route('corporate.sponsors.create') }}" wire:navigate
               class="rounded-lg bg-cap-blue px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700">
                + New sponsor
            </a>
        </header>

        <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 md:p-6">
            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <label class="sr-only" for="sponsor-status">Filter by deal status</label>
                <select id="sponsor-status" wire:model.live="status"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-cap-blue focus:outline-none focus:ring-2 focus:ring-blue-100">
                    <option value="all">All statuses</option>
                    <option value="negotiating">In negotiation</option>
                    <option value="finalized">Finalized</option>
                    <option value="cancelled">Cancelled</option>
                </select>

                <label class="sr-only" for="sponsor-search">Search sponsors</label>
                <input id="sponsor-search" type="search" wire:model.live.debounce.300ms="search"
                       placeholder="Search sponsors"
                       class="w-full rounded-lg border border-slate-300 px-4 py-2 text-sm placeholder:text-slate-400 focus:border-cap-blue focus:outline-none focus:ring-2 focus:ring-blue-100 md:max-w-sm">
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500">
                            <th class="px-3 py-3">Organization</th>
                            <th class="w-[180px] whitespace-nowrap px-2 py-3">Dates of Stay</th>
                            <th class="px-3 py-3">Agreed amount</th>
                            <th class="px-3 py-3">Deal status</th>
                            <th class="px-3 py-3">Team handling it</th>
                            <th class="w-16 min-w-16 px-0 py-3" aria-label="Reserved for a future column"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($sponsors as $sponsor)
                            @php
                                $statusStyle = match ($sponsor->deal_status) {
                                    'finalized' => 'bg-cap-teal text-blue-900',
                                    'cancelled' => 'bg-cap-red text-red-800',
                                    default => 'bg-cap-amber text-amber-900',
                                };
                                $statusLabel = match ($sponsor->deal_status) {
                                    'finalized' => 'Finalized',
                                    'cancelled' => 'Cancelled',
                                    default => 'In negotiation',
                                };
                                $stage = $sponsor->stage;
                                $stayStart = $sponsor->eventDays->min('event_date');
                                $stayEnd = $sponsor->eventDays->max('event_date');
                            @endphp
                            <tr wire:key="sponsor-{{ $sponsor->id }}" class="hover:bg-slate-50">
                                <td class="px-3 py-4">
                                    <a href="{{ route('corporate.sponsors.show', $sponsor) }}" wire:navigate class="font-semibold text-slate-900 hover:text-cap-blue">
                                        {{ $sponsor->organization_name }}
                                    </a>
                                </td>
                                <td class="w-[180px] whitespace-nowrap px-2 py-4 text-slate-600">
                                    @if ($stayStart && $stayEnd)
                                        {{ $stayStart->format('m/d/Y') }} - {{ $stayEnd->format('m/d/Y') }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-3 py-4 text-slate-700">
                                    {{ $sponsor->agreed_amount === null ? '—' : 'BDT '.number_format((float) $sponsor->agreed_amount, 2) }}
                                </td>
                                <td class="px-3 py-4">
                                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $statusStyle }}">{{ $statusLabel }}</span>
                                </td>
                                <td class="px-3 py-4 text-slate-600">{{ $stage->owner()?->name ?? '—' }}</td>
                                <td class="w-16 min-w-16 px-0 py-4" aria-hidden="true"></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-3 py-10 text-center text-slate-500">No sponsors match your search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div>{{ $sponsors->links() }}</div>
        </section>
    </div>
</main>
