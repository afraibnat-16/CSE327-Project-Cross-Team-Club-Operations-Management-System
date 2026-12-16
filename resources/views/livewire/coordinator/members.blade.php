<?php

use App\Enums\Team;
use App\Models\User;
use App\Patterns\Proxy\AccessDenied;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

// Members (Coordinator only): add a member, edit their details, switch them on or off.
// This page never saves anything itself; every change goes through the member service.
new #[Layout('components.layouts.app')] class extends Component {
    public string $errorMessage = '';
    public string $successMessage = '';

    // The "add member" form.
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $team = 'corporate';
    public string $phone = '';

    // The member being edited (0 means nobody) and the edit form's values.
    public int $editingId = 0;
    public string $editName = '';
    public string $editPhone = '';
    public string $editTeam = 'corporate';

    /** Save the new member, then clear the form. */
    public function add(): void
    {
        $this->run(function ($actor) {
            Services::members()->addMember($this->name, trim($this->email), $this->password, Team::from($this->team), $this->phone ?: null, $actor);
            $this->successMessage = $this->name.' was added.';
            $this->reset('name', 'email', 'password', 'phone');
        });
    }

    /** Open the edit form for one member. */
    public function edit(int $userId): void
    {
        $member = User::findOrFail($userId);
        $this->editingId = $member->id;
        $this->editName = $member->name;
        $this->editPhone = $member->phone ?? '';
        $this->editTeam = $member->team->value;
        $this->errorMessage = $this->successMessage = '';
    }

    /** Close the edit form without saving. */
    public function cancelEdit(): void
    {
        $this->editingId = 0;
    }

    /** Save the edited details. */
    public function save(): void
    {
        $this->run(function ($actor) {
            Services::members()->updateMember($this->editingId, $this->editName, $this->editPhone ?: null, Team::from($this->editTeam), $actor);
            $this->successMessage = 'Details saved.';
            $this->editingId = 0;
        });
    }

    /** Switch a member off or back on. */
    public function toggle(int $userId): void
    {
        $this->run(function ($actor) use ($userId) {
            $member = User::findOrFail($userId);
            Services::members()->setActive($userId, ! $member->active, $actor);
            $this->successMessage = $member->name.($member->active ? ' was switched off.' : ' was switched on.');
        });
    }

    /** Run one change and show a refusal in the red banner instead of failing. */
    private function run(callable $change): void
    {
        $this->errorMessage = $this->successMessage = '';

        try {
            $change(Actor::fromUser(auth()->user()));
        } catch (AccessDenied|\DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    /** Collect everything the page shows. */
    public function with(): array
    {
        return [
            'teams' => Team::cases(),
            'members' => User::orderBy('team')->orderBy('name')->get()->groupBy(fn ($user) => $user->team->value),
        ];
    }
}; ?>

<main class="min-h-screen bg-slate-50 p-5 text-slate-900 md:p-8">
    <div class="mx-auto max-w-7xl space-y-5">
        <header>
            <h1 class="text-3xl font-bold">Members</h1>
            <p class="mt-1 text-sm text-slate-600">Add the people who use CAPTrack. A member who is switched off cannot log in, but their history stays.</p>
        </header>

        {{-- A refused action shows its message here, never a stack trace. --}}
        @if ($errorMessage !== '')
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errorMessage }}</div>
        @endif
        @if ($successMessage !== '')
            <div role="status" class="rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-800">{{ $successMessage }}</div>
        @endif

        <div class="grid items-start gap-5 xl:grid-cols-[1.6fr_1fr]">
            {{-- Everyone, grouped by team --}}
            <section class="space-y-5">
                @foreach ($teams as $teamCase)
                    <div class="rounded-xl border border-slate-200 bg-white p-5">
                        <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">{{ ucfirst($teamCase->value) }}</h2><span class="text-sm text-slate-500">{{ count($members[$teamCase->value] ?? []) }}</span></div>
                        <div class="divide-y divide-slate-100">
                            @forelse ($members[$teamCase->value] ?? [] as $member)
                                <div wire:key="member-{{ $member->id }}" class="py-3 first:pt-0">
                                    @if ($editingId === $member->id)
                                        <div class="grid gap-2 sm:grid-cols-3">
                                            <input wire:model="editName" aria-label="Name" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                            <input wire:model="editPhone" aria-label="Phone" placeholder="Phone" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                            <select wire:model="editTeam" aria-label="Team" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                                @foreach ($teams as $option)<option value="{{ $option->value }}">{{ ucfirst($option->value) }}</option>@endforeach
                                            </select>
                                        </div>
                                        <div class="mt-2 flex gap-2">
                                            <button type="button" wire:click="save" class="rounded-lg bg-cap-blue px-4 py-2 text-sm font-semibold text-white">Save</button>
                                            <button type="button" wire:click="cancelEdit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                                        </div>
                                    @else
                                        <div class="flex flex-wrap items-center justify-between gap-3">
                                            <div class="min-w-[180px] flex-1">
                                                <p class="font-semibold {{ $member->active ? '' : 'text-slate-400 line-through' }}">{{ $member->name }}</p>
                                                <p class="text-xs text-slate-600">{{ $member->email }}@if ($member->phone) · {{ $member->phone }}@endif</p>
                                            </div>
                                            @if (! $member->active)<span class="rounded-full bg-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700">Switched off</span>@endif
                                            <button type="button" wire:click="edit({{ $member->id }})" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Edit</button>
                                            <button type="button" wire:click="toggle({{ $member->id }})" class="rounded-lg border px-3 py-2 text-sm font-semibold {{ $member->active ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-teal-300 bg-teal-50 text-teal-800' }}">{{ $member->active ? 'Switch off' : 'Switch on' }}</button>
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="py-2 text-sm text-slate-500">Nobody in this team yet.</p>
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </section>

            {{-- Add a member --}}
            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="mb-3 font-bold">Add a member</h2>
                <form wire:submit="add" class="space-y-3">
                    <label class="block text-sm font-medium">Full name<input wire:model="name" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"></label>
                    <label class="block text-sm font-medium">Email<input wire:model="email" type="email" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"></label>
                    <label class="block text-sm font-medium">Team
                        <select wire:model="team" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            @foreach ($teams as $option)<option value="{{ $option->value }}">{{ ucfirst($option->value) }}</option>@endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium">Phone (optional)<input wire:model="phone" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"></label>
                    <label class="block text-sm font-medium">First password (at least 8 characters)<input wire:model="password" type="text" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"></label>
                    <button type="submit" class="w-full rounded-lg bg-cap-blue px-4 py-2.5 text-sm font-semibold text-white">Add member</button>
                </form>
            </section>
        </div>
    </div>
</main>
