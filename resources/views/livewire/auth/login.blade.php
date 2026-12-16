<?php

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.plain')] class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    // The team the member says they are signing in as (empty = not chosen).
    public string $role = '';

    /** Pick which team to sign in as. */
    public function chooseRole(string $role): void
    {
        $this->role = in_array($role, ['corporate', 'admin', 'provision', 'coordinator'], true) ? $role : '';
        $this->resetErrorBag();
    }

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->ensureIsNotRateLimited();

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        Session::regenerate();

        // If a team was chosen, the account must belong to it.
        if ($this->role !== '' && Auth::user()->team?->value !== $this->role) {
            Auth::logout();
            Session::invalidate();
            Session::regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This account is not a '.ucfirst($this->role).' member.',
            ]);
        }

        // A member the Coordinator switched off cannot log in.
        if (! Auth::user()->active) {
            Auth::logout();
            Session::invalidate();
            Session::regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This account is switched off. Please ask the Coordinator.',
            ]);
        }

        $teamHome = Auth::user()->homeUrl();

        $this->redirectIntended(default: $teamHome, navigate: true);
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
}; ?>

<div class="w-full max-w-lg">
    <div class="mb-6 text-center">
        <img src="{{ asset('images/nsu-acm-sc.png') }}" alt="NSU ACM Student Chapter" class="mx-auto h-24 w-auto">
        <h1 class="mt-3 text-2xl font-bold tracking-tight text-slate-900">Welcome to CAPTrack</h1>
        <span class="mx-auto mt-2 block h-0.5 w-12 rounded-full bg-gradient-to-r from-[#2f92d0] to-[#e8892b]"></span>
        <p class="mt-1 text-sm text-slate-500">Who are you signing in as?</p>
    </div>

    @php
        $roles = [
            'corporate' => ['Corporate', 'Sponsors and deals'],
            'admin' => ['Admin', 'Approvals and gate passes'],
            'provision' => ['Provision', 'Booth setup and gate'],
            'coordinator' => ['Coordinator', 'The whole CAP Force'],
        ];
    @endphp

    {{-- Step 1: choose the team --}}
    <div class="grid grid-cols-2 gap-3">
        @foreach ($roles as $key => [$label, $hint])
            <button type="button" wire:click="chooseRole('{{ $key }}')"
                class="rounded-xl border bg-white px-4 py-4 text-left shadow-sm transition hover:border-blue-300 {{ $role === $key ? 'border-[#2f92d0] ring-2 ring-[#2f92d0]/30' : 'border-slate-200' }}">
                <span class="flex items-center justify-between font-semibold text-slate-900">{{ $label }}@if ($role === $key)<span class="size-2 rounded-full bg-[#e8892b]"></span>@endif</span>
                <span class="mt-0.5 block text-xs text-slate-500">{{ $hint }}</span>
            </button>
        @endforeach
    </div>

    {{-- Step 2: email and password, shown once a team is chosen --}}
    @if ($role !== '')
        <form wire:submit="login" class="mt-5 space-y-4 rounded-xl border border-slate-200 border-t-4 border-t-[#2f92d0] bg-white p-5 shadow-sm">
            <x-auth-session-status class="text-center" :status="session('status')" />

            <div>
                <label for="email" class="mb-1 block text-sm font-medium text-slate-700">Email address</label>
                <input id="email" wire:model="email" type="email" required autofocus autocomplete="email" placeholder="{{ $role }}@captrack.test" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#2f92d0] focus:outline-none focus:ring-2 focus:ring-[#2f92d0]/30">
                @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <div class="mb-1 flex items-center justify-between">
                    <label for="password" class="text-sm font-medium text-slate-700">Password</label>
                    <a href="{{ route('password.request') }}" class="text-xs text-[#2680b8] hover:underline">Forgot your password?</a>
                </div>
                <input id="password" wire:model="password" type="password" required autocomplete="current-password" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#2f92d0] focus:outline-none focus:ring-2 focus:ring-[#2f92d0]/30">
                @error('password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" wire:model="remember" class="rounded border-slate-300"> Remember me</label>

            <button type="submit" class="w-full rounded-lg bg-[#2f92d0] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#2680b8]">Sign in as {{ $roles[$role][0] }}</button>
        </form>
    @endif
</div>
