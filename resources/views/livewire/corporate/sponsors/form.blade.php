<?php

use App\Enums\Stage;
use App\Models\Note;
use App\Models\Sponsor;
use App\Patterns\Adapter\EloquentSponsorAdapter;
use App\Patterns\Builder\SponsorBuilder;
use App\Patterns\Facade\StageTracker;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Carbon\CarbonPeriod;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public ?int $sponsorId = null;
    public string $organizationName = '';
    public string $type = 'Booth';
    public string $contactName = '';
    public string $contactPhone = '';
    public string $contactEmail = '';
    public string $agreedAmount = '';
    public string $items = '';
    public string $setupNeeds = '';
    public string $stayStartDate = '';
    public string $stayEndDate = '';
    public string $electricityChoice = '';
    public array $representatives = [];
    public bool $showRepresentatives = false;
    public string $representativeLimitMessage = '';
    public string $dealStatus = 'negotiating';
    public string $noteBody = '';
    public string $followUpOn = '';
    public string $errorMessage = '';
    public string $successMessage = '';

    // Keep the selected deal status visible while the form is being edited.
    public function selectDealStatus(string $status): void
    {
        if (in_array($status, ['negotiating', 'finalized', 'cancelled'], true)) {
            $this->dealStatus = $status;
        }
    }

    // Load the existing sponsor when this page is opened for editing.
    public function mount(?int $sponsor = null): void
    {
        // A new sponsor starts with no representative rows; the member adds them as needed.
        $this->representatives = [];

        if ($sponsor === null) {
            return;
        }

        $record = Sponsor::with(['representatives', 'eventDays'])->findOrFail($sponsor);
        $this->sponsorId = $record->id;
        $this->organizationName = $record->organization_name;
        $this->type = $record->type;
        $this->contactName = $record->contact_name;
        $this->contactPhone = $record->contact_phone;
        $this->contactEmail = $record->contact_email ?? '';
        $this->agreedAmount = $record->agreed_amount ?? '';
        $this->items = $record->items ?? '';
        $this->setupNeeds = $record->setup_needs ?? '';
        $this->stayStartDate = $record->eventDays->min('event_date')?->format('Y-m-d') ?? '';
        $this->stayEndDate = $record->eventDays->max('event_date')?->format('Y-m-d') ?? '';
        $this->electricityChoice = $record->requires_electricity ? 'yes' : 'no';
        $this->representatives = $record->representatives
            ->map(fn ($representative) => ['name' => $representative->name, 'phone' => $representative->phone])
            ->all();
        $this->dealStatus = $record->deal_status;
    }

    // Save sponsor information only through the permission-checking service.
    public function saveSponsor(): void
    {
        $this->reset(['errorMessage', 'successMessage']);
        $validated = $this->validate([
            'organizationName' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:255'],
            'contactName' => ['required', 'string', 'max:255'],
            'contactPhone' => ['required', 'string', 'max:255'],
            'contactEmail' => ['required', 'email', 'max:255'],
            'agreedAmount' => ['required', 'numeric', 'min:0'],
            'items' => ['required', 'string'],
            'setupNeeds' => ['required', 'string'],
            'electricityChoice' => ['required', 'in:yes,no'],
            'stayStartDate' => ['required', 'date'],
            'stayEndDate' => ['required', 'date', 'after_or_equal:stayStartDate'],
            'representatives' => ['array', 'max:5'],
            'representatives.*.name' => ['nullable', 'string', 'max:255'],
            'representatives.*.phone' => ['nullable', 'string', 'max:255'],
        ]);

        $representatives = [];
        foreach ($this->representatives as $index => $representative) {
            $name = trim($representative['name'] ?? '');
            $phone = trim($representative['phone'] ?? '');

            if ($name !== '' && $phone === '') {
                throw ValidationException::withMessages([
                    "representatives.$index.phone" => 'Enter a phone number for this representative.',
                ]);
            }

            if ($phone !== '') {
                $representatives[] = ['name' => $name !== '' ? $name : null, 'phone' => $phone];
            }
        }

        $builder = (new SponsorBuilder)
            ->name($validated['organizationName'])
            ->type($validated['type'])
            ->contact($validated['contactName'], $validated['contactPhone'], $validated['contactEmail'] ?? '')
            ->needsElectricity($validated['electricityChoice'] === 'yes')
            ->items($validated['items']);

        $builder->amount((float) $validated['agreedAmount']);

        $data = $builder->build();
        $data['agreed_amount'] = (float) $validated['agreedAmount'];
        $data['setup_needs'] = $validated['setupNeeds'];
        $data['event_dates'] = collect(CarbonPeriod::create($validated['stayStartDate'], $validated['stayEndDate']))
            ->map(fn ($date) => $date->format('Y-m-d'))
            ->all();

        $data['representatives'] = $representatives;

        $actor = Actor::fromUser(auth()->user());

        try {
            $service = Services::sponsors();

            if ($this->sponsorId === null) {
                $this->sponsorId = $service->createSponsor($data, $actor);
            } else {
                $service->updateSponsor($this->sponsorId, $data, $actor);
            }

            $record = Sponsor::findOrFail($this->sponsorId);
            if ($this->dealStatus === 'finalized' && $record->deal_status !== 'finalized') {
                $service->finalizeDeal($record->id, $actor);
            } elseif ($this->dealStatus === 'cancelled' && $record->deal_status !== 'cancelled') {
                $service->cancelDeal($record->id, $actor);
            }

            $this->successMessage = 'Sponsor saved.';
            $this->redirectRoute('corporate.sponsors.show', ['sponsor' => $this->sponsorId], navigate: true);
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    // Add another representative row, up to the five-person limit.
    public function addRepresentative(): void
    {
        $this->representativeLimitMessage = '';
        $this->showRepresentatives = true;

        if (count($this->representatives) >= 5) {
            $this->representativeLimitMessage = 'You cannot bring more representatives.';

            return;
        }

        $this->representatives[] = ['name' => '', 'phone' => ''];
    }

    // Remove a representative row and keep the remaining numbers in order.
    public function removeRepresentative(int $index): void
    {
        unset($this->representatives[$index]);
        $this->representatives = array_values($this->representatives);
        $this->resetValidation();
    }

    // Add a note through the same service used for every other change.
    public function addNote(): void
    {
        $this->reset(['errorMessage', 'successMessage']);

        if ($this->sponsorId === null) {
            $this->errorMessage = 'Save the sponsor before adding a note.';

            return;
        }

        $validated = $this->validate([
            'noteBody' => ['required', 'string', 'max:5000'],
            'followUpOn' => ['nullable', 'date'],
        ]);

        try {
            Services::sponsors()->addNote(
                $this->sponsorId,
                $validated['noteBody'],
                $validated['followUpOn'] ?: null,
                Actor::fromUser(auth()->user()),
            );
            $this->reset('noteBody', 'followUpOn');
            $this->successMessage = 'Note added.';
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    // Load notes and missing checklist items for an existing sponsor.
    public function with(): array
    {
        $record = $this->sponsorId === null
            ? null
            : Sponsor::with(['notes.user', 'representatives', 'approvals', 'eventDays'])->find($this->sponsorId);

        return [
            'sponsor' => $record,
            'notes' => $record?->notes()->with('user')->latest()->get() ?? collect(),
            'missing' => $record && $record->stage !== Stage::Completed && $record->stage !== Stage::Cancelled
                ? (new StageTracker)->evaluate(new EloquentSponsorAdapter($record))->missing
                : [],
        ];
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        @if ($errorMessage !== '')
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errorMessage }}</div>
        @endif
        @if ($successMessage !== '')
            <div role="status" class="rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900">{{ $successMessage }}</div>
        @endif
        @if ($missing !== [])
            <section class="rounded-lg border border-amber-200 bg-cap-amber p-4 text-amber-950">
                <h2 class="font-bold">Still needed for the next stage</h2>
                <ul class="mt-2 list-inside list-disc text-sm">
                    @foreach ($missing as $item)<li>{{ $item }}</li>@endforeach
                </ul>
            </section>
        @endif

        <header class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold">{{ $sponsor?->organization_name ?? 'New sponsor' }}</h1>
                @if ($sponsor)<p class="mt-1 text-sm text-slate-600">{{ $sponsor->type }} · added {{ $sponsor->created_at->format('j M') }}</p>@endif
            </div>
            <button type="button" wire:click="saveSponsor" @if ($dealStatus === 'cancelled') wire:confirm="Cancel this sponsor deal?" @endif class="rounded-lg bg-cap-blue px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
        </header>

        <div class="grid items-start gap-5 xl:grid-cols-[1.2fr_0.8fr]">
            <div class="space-y-5">
                <section class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="mb-3 font-bold">Deal status</h2>
                    <div class="inline-flex overflow-hidden rounded-lg border border-slate-300">
                        @foreach (['negotiating' => 'In negotiation', 'finalized' => 'Finalized', 'cancelled' => 'Cancelled'] as $value => $label)
                            <button type="button" wire:click="selectDealStatus('{{ $value }}')"
                                    style="{{ $dealStatus === $value ? ($value === 'cancelled' ? 'background-color:#dc2626;color:#fff' : ($value === 'finalized' ? 'background-color:#16a34a;color:#fff' : 'background-color:#2563eb;color:#fff')) : 'background-color:#fff;color:#334155' }}"
                                    class="border-r border-slate-300 px-4 py-2 text-sm font-semibold last:border-r-0">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <p class="mt-3 text-sm text-slate-600">Finalizing sends a complete sponsor to the Admin team. The amount and a representative are needed for the next stage.</p>
                </section>

                <section class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="mb-4 font-bold">Sponsor details</h2>
                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach ([['organizationName', 'Organization'], ['type', 'Type'], ['contactName', 'Contact person'], ['contactPhone', 'Phone'], ['contactEmail', 'Email']] as [$field, $label])
                            <label class="grid gap-1 text-sm font-medium">
                                <span>{{ $label }}@if (in_array($field, ['organizationName', 'type', 'contactName', 'contactPhone', 'contactEmail'], true)) <span class="text-red-600">*</span>@endif</span>
                                <input wire:model="{{ $field }}" @if ($field === 'agreedAmount') type="number" min="0" step="0.01" @elseif ($field === 'contactEmail') type="email" @else type="text" @endif class="rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-cap-blue focus:outline-none focus:ring-2 focus:ring-blue-100">
                                @error($field)<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                            </label>
                        @endforeach
                        <div class="md:col-span-2">
                            <button type="button" wire:click="addRepresentative" class="rounded-lg bg-cap-blue px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">+ Add Representative</button>
                            @if ($representativeLimitMessage)<p class="mt-2 text-sm text-red-700">{{ $representativeLimitMessage }}</p>@endif
                            @error('representatives')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        @if ($showRepresentatives)
                            @foreach ($representatives as $index => $representative)
                                <div wire:key="representative-row-{{ $index }}" class="grid gap-3 md:col-span-2 md:grid-cols-2 md:gap-4">
                                    <label class="grid gap-1 text-sm font-medium">
                                        <span class="flex items-center gap-2">Representative {{ $index + 1 }}
                                            <button type="button" wire:click="removeRepresentative({{ $index }})" aria-label="Remove representative {{ $index + 1 }}" title="Remove representative" class="flex size-5 items-center justify-center rounded-full text-xs text-slate-500 hover:bg-red-100 hover:text-red-700">×</button>
                                        </span>
                                        <input wire:model="representatives.{{ $index }}.name" type="text" class="rounded-lg border border-slate-300 px-3 py-2 font-normal" placeholder="Name">
                                        @error("representatives.$index.name")<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                                    </label>
                                    <label class="grid gap-1 text-sm font-medium"><span>Phone number <span class="text-red-600">*</span></span>
                                        <input wire:model="representatives.{{ $index }}.phone" type="text" class="rounded-lg border border-slate-300 px-3 py-2 font-normal" placeholder="Phone number">
                                        @error("representatives.$index.phone")<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                                    </label>
                                </div>
                            @endforeach
                        @endif
                        <label class="grid gap-1 text-sm font-medium">Agreed amount (BDT) <span class="text-red-600">*</span>
                            <input wire:model="agreedAmount" type="number" min="0" step="0.01" class="rounded-lg border border-slate-300 px-3 py-2 font-normal focus:border-cap-blue focus:outline-none focus:ring-2 focus:ring-blue-100">
                            @error('agreedAmount')<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <fieldset class="grid gap-2 self-center text-sm font-medium">
                            <legend>Requires electricity <span class="text-red-600">*</span></legend>
                            <div class="flex gap-5">
                                <label class="flex items-center gap-2 font-normal"><input type="radio" wire:model="electricityChoice" value="yes"> Yes</label>
                                <label class="flex items-center gap-2 font-normal"><input type="radio" wire:model="electricityChoice" value="no"> No</label>
                            </div>
                            @error('electricityChoice')<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                        </fieldset>
                        <label class="grid gap-1 text-sm font-medium">Items <span class="text-red-600">*</span><textarea wire:model="items" rows="3" class="rounded-lg border border-slate-300 px-3 py-2 font-normal"></textarea>@error('items')<span class="text-xs text-red-700">{{ $message }}</span>@enderror</label>
                        <label class="grid gap-1 text-sm font-medium">Setup needs <span class="text-red-600">*</span><textarea wire:model="setupNeeds" rows="3" class="rounded-lg border border-slate-300 px-3 py-2 font-normal"></textarea>@error('setupNeeds')<span class="text-xs text-red-700">{{ $message }}</span>@enderror</label>
                    </div>
                </section>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-4 flex items-center justify-between"><h2 class="font-bold">Notes</h2><span class="text-xs text-slate-500">Team notes</span></div>
                <textarea wire:model="noteBody" rows="3" placeholder="Write a note..." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                <div class="mt-3">
                    <label class="mb-2 block text-sm font-semibold">Dates of Stay <span class="text-red-600">*</span></label>
                    <div class="flex items-center gap-2">
                        <input type="date" wire:model="stayStartDate" aria-label="Stay start date" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <span class="text-slate-500">-</span>
                        <input type="date" wire:model="stayEndDate" aria-label="Stay end date" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    @error('stayStartDate')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                    @error('stayEndDate')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                </div>
                @error('noteBody')<p class="mt-1 text-xs text-red-700">{{ $message }}</p>@enderror
                <div class="mt-5 space-y-3">
                    @forelse ($notes as $note)
                        <article class="rounded-lg border border-slate-200 p-4">
                            <p class="text-sm">{{ $note->body }}</p>
                            <p class="mt-2 text-xs text-slate-500">{{ $note->user?->name ?? 'Member' }} · {{ $note->created_at->format('j M Y') }}</p>
                            @if ($note->follow_up_on)<span class="mt-2 inline-flex rounded-full bg-cap-amber px-3 py-1 text-xs font-semibold text-amber-900">Follow-up {{ $note->follow_up_on->format('j M') }}</span>@endif
                        </article>
                    @empty
                        <p class="text-sm text-slate-500">No notes yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</main>
