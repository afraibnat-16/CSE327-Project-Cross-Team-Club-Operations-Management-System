<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth', 'verified', 'corporate.team'])->prefix('corporate')->name('corporate.')->group(function () {
    Route::view('/', 'corporate.placeholder', ['page' => 'Dashboard'])->name('dashboard');
    Route::view('/sponsors', 'corporate.placeholder', ['page' => 'Sponsor tracker'])->name('sponsors.index');
    Route::view('/sponsors/create', 'corporate.placeholder', ['page' => 'Add sponsor'])->name('sponsors.create');
    Route::view('/sponsors/{sponsor}', 'corporate.placeholder', ['page' => 'Sponsor details'])->name('sponsors.show');
});

// These team home pages are temporary landing pages until their team screens are built.
Route::middleware(['auth', 'verified'])->prefix('teams')->name('teams.')->group(function () {
    Route::view('/admin', 'dashboard', ['teamHome' => 'Admin'])->name('admin');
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
