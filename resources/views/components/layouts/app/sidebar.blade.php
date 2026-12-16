<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky stashable class="border-r border-cap-navy bg-cap-navy text-white">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ match (auth()->user()->team) {
                \App\Enums\Team::Corporate => route('corporate.dashboard'),
                \App\Enums\Team::Provision => route('provision.dashboard'),
                \App\Enums\Team::Coordinator => route('coordinator.dashboard'),
                default => route('dashboard'),
            } }}" class="mr-5 flex items-center gap-3 px-3 py-4" wire:navigate>
                <span class="flex size-9 items-center justify-center rounded-xl bg-cap-blue font-bold text-white">C</span>
                <span class="grid"><strong>CAPTrack</strong><small class="text-blue-100">{{ auth()->user()->team?->name ?? 'Member' }} workspace</small></span>
            </a>

            <flux:navlist variant="outline">
                <flux:navlist.group heading="Workspace" class="grid">
                    @if (auth()->user()->team === \App\Enums\Team::Corporate)
                        <flux:navlist.item icon="home" :href="route('corporate.dashboard')" :current="request()->routeIs('corporate.dashboard')" wire:navigate>Dashboard</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('corporate.sponsors.index')" :current="request()->routeIs('corporate.sponsors.index')" wire:navigate>Sponsor tracker</flux:navlist.item>
                        <flux:navlist.item icon="plus" :href="route('corporate.sponsors.create')" :current="request()->routeIs('corporate.sponsors.create')" wire:navigate>Add sponsor</flux:navlist.item>
                    @elseif (auth()->user()->team === \App\Enums\Team::Provision)
                        <flux:navlist.item icon="home" :href="route('provision.dashboard')" :current="request()->routeIs('provision.dashboard')" wire:navigate>Dashboard</flux:navlist.item>
                        <flux:navlist.item icon="wrench-screwdriver" :href="route('provision.setup')" :current="request()->routeIs('provision.setup', 'provision.setup.show')" wire:navigate>Setup planning</flux:navlist.item>
                        <flux:navlist.item icon="truck" :href="route('provision.event-day')" :current="request()->routeIs('provision.event-day')" wire:navigate>Event day</flux:navlist.item>
                    @endif
                    @if (auth()->user()->team === \App\Enums\Team::Admin)
                        @php
                            $unclaimedSponsors = \App\Models\Sponsor::where('deal_status', 'finalized')
                                ->whereDoesntHave('assignments', fn ($query) => $query->where('team', 'admin')->where('duty', 'owner'))
                                ->count();
                        @endphp
                        <flux:navlist.item icon="home" :href="route('admin.dashboard')" :current="request()->routeIs('admin.dashboard')" wire:navigate>Dashboard</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('admin.pool')" :current="request()->routeIs('admin.pool')" wire:navigate>Sponsor pool <span class="ml-2 rounded-full bg-cap-amber px-2 py-0.5 text-xs font-bold text-amber-900">{{ $unclaimedSponsors }}</span></flux:navlist.item>
                        <flux:navlist.item icon="briefcase" :href="route('admin.my-sponsors')" :current="request()->routeIs('admin.my-sponsors', 'admin.sponsors.show')" wire:navigate>My sponsors</flux:navlist.item>
                    @endif
                    @if (auth()->user()->team === \App\Enums\Team::Coordinator)
                        @php
                            // Work nobody has taken yet: sponsors without an Admin owner, plus booths without a setup crew.
                            $unassignedItems = \App\Models\Sponsor::needsAdminOwner()->count() + \App\Models\Sponsor::needsCrew()->count();
                        @endphp
                        <flux:navlist.item icon="home" :href="route('coordinator.dashboard')" :current="request()->routeIs('coordinator.dashboard')" wire:navigate>Dashboard</flux:navlist.item>
                        <flux:navlist.item icon="users" :href="route('coordinator.booths')" :current="request()->routeIs('coordinator.booths')" wire:navigate>Booths</flux:navlist.item>
                        <flux:navlist.item icon="clipboard-document-check" :href="route('coordinator.assign')" :current="request()->routeIs('coordinator.assign')" wire:navigate>Assign tasks @if ($unassignedItems > 0)<span class="ml-2 rounded-full bg-cap-amber px-2 py-0.5 text-xs font-bold text-amber-900">{{ $unassignedItems }}</span>@endif</flux:navlist.item>
                        <flux:navlist.item icon="user-plus" :href="route('coordinator.members')" :current="request()->routeIs('coordinator.members')" wire:navigate>Members</flux:navlist.item>
                    @endif
                </flux:navlist.group>
            </flux:navlist>

            <flux:spacer />

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevrons-up-down"
                />

                <flux:menu class="w-[220px]">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Settings</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            {{ __('Log Out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Settings</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            {{ __('Log Out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @fluxScripts
    </body>
</html>
