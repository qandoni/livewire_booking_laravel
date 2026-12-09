<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::view('/', 'welcome');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::prefix('rooms')->name('rooms.')->middleware('auth')->group(function () {
    Volt::route('/', 'rooms.index')->name('index');

    Route::middleware('role:admin')->group(function () {
        Volt::route('/create', 'rooms.form')->name('create');
        Volt::route('/{room}/edit', 'rooms.form')->name('edit');
    });
});

Route::prefix('addons')->name('addons.')->middleware(['auth', 'role:admin'])->group(function () {
    Volt::route('/', 'addons.index')->name('index');
    Volt::route('/create', 'addons.form')->name('create');
    Volt::route('/{addon}/edit', 'addons.form')->name('edit');
});

Route::prefix('bookings')->name('booking.')->middleware('auth')->group(function () {
    Volt::route('/', 'bookings.index')->name('index');
    Volt::route('/create', 'bookings.form')->name('create');
    Volt::route('/{booking}/payment', 'bookings.payment')->name('payment');
    Volt::route('/{booking}/edit', 'bookings.form')->name('edit');
});

require __DIR__.'/auth.php';
