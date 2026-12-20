<?php

use App\Models\Sponsor;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// The first page: a short splash screen that leads to the login page. Members who are already logged in go straight to their team's home.
Route::get('/', function () {
    return auth()->check() ? redirect(auth()->user()->homeUrl()) : view('splash');
})->name('home');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth', 'verified', 'team:corporate,coordinator'])->prefix('corporate')->name('corporate.')->group(function () {
    Volt::route('/', 'corporate.dashboard')->name('dashboard');
    Volt::route('/sponsors', 'corporate.sponsors.index')->name('sponsors.index');
    Volt::route('/sponsors/create', 'corporate.sponsors.form')->name('sponsors.create');
    Volt::route('/sponsors/{sponsor}', 'corporate.sponsors.form')->name('sponsors.show');
});

Route::middleware(['auth', 'verified', 'team:admin,coordinator'])->prefix('admin')->name('admin.')->group(function () {
    Volt::route('/', 'admin.dashboard')->name('dashboard');
    Volt::route('/pool', 'admin.sponsors.pool')->name('pool');
    Route::get('/my-sponsors', function () {
        $sponsor = Sponsor::query()
            ->whereHas('assignments', fn ($query) => $query->where('team', 'admin')->where('duty', 'owner')->where('user_id', auth()->id()))
            ->orderBy('organization_name')
            ->first();

        return $sponsor
            ? redirect()->route('admin.sponsors.show', $sponsor)
            : redirect()->route('admin.dashboard')->with('status', 'You do not have any assigned sponsors yet.');
    })->name('my-sponsors');
    Volt::route('/sponsors/{sponsor}', 'admin.sponsors.show')->name('sponsors.show');
});

// Provision screens: the dashboard, setup planning (with or without a selected booth) and the gate page.
Route::middleware(['auth', 'verified', 'team:provision,coordinator'])->prefix('provision')->name('provision.')->group(function () {
    Volt::route('/', 'provision.dashboard')->name('dashboard');
    Volt::route('/setup', 'provision.setup')->name('setup');
    Volt::route('/setup/{sponsor}', 'provision.setup')->name('setup.show');
    Volt::route('/event-day', 'provision.event-day')->name('event-day');
});

// Coordinator screens: overview, all booths and assigning work. Only the Coordinator may open them.
Route::middleware(['auth', 'verified', 'team:coordinator'])->prefix('coordinator')->name('coordinator.')->group(function () {
    Volt::route('/', 'coordinator.dashboard')->name('dashboard');
    Volt::route('/booths', 'coordinator.booths')->name('booths');
    Volt::route('/assign', 'coordinator.assign')->name('assign');
    Volt::route('/members', 'coordinator.members')->name('members');
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
