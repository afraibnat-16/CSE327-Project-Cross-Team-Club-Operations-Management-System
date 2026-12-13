<?php

use App\Models\Sponsor;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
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

// These team home pages are temporary landing pages until their team screens are built.
Route::middleware(['auth', 'verified'])->prefix('teams')->name('teams.')->group(function () {
    Route::view('/provision', 'dashboard', ['teamHome' => 'Provision'])->name('provision');
    Route::view('/coordinator', 'dashboard', ['teamHome' => 'Coordinator'])->name('coordinator');
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
