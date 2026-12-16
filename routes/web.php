<?php

use App\Models\Room;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

Volt::route('/', 'rooms.index');
Volt::route('/statistics', 'statistics')->middleware(['auth', 'role:admin'])->name('statistics');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::prefix('rooms')->name('rooms.')->group(function () {
    Volt::route('/', 'rooms.index')->name('index');

    Route::get('/{room}/photo', function (Room $room) {
        abort_unless($room->hasPhoto() && ($room->is_active || auth()->user()?->hasRole('admin')), 404);

        return Storage::disk('local')->response($room->photo_path);
    })->name('photo');

    Route::middleware(['auth', 'role:admin'])->group(function () {
        Volt::route('/archive', 'rooms.index')->name('archive');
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
