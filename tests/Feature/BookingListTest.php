<?php

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

it('paginates admin bookings and limits room searches to visible bookings', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => 'admin']));
    $user = User::factory()->create();
    $first = Room::create(['name' => 'Малая сцена', 'price_per_hour' => 500]);
    $second = Room::create(['name' => 'Большая сцена', 'price_per_hour' => 800]);

    foreach (range(1, 41) as $day) {
        $start = today()->addDays($day);
        Booking::forceCreate([
            'room_id' => $day === 1 ? $first->id : $second->id,
            'user_id' => $day === 1 ? $user->id : $admin->id,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours(2),
            'payment_status' => 'paid',
        ]);
    }

    $this->actingAs($admin);
    Volt::test('bookings.index')
        ->assertViewHas('bookings', fn ($page) => $page->count() === 20 && $page->total() === 41)
        ->assertDontSee('Малая сцена')
        ->call('nextPage')->assertSee('Страница 2 из 3')
        ->assertViewHas('bookings', fn ($page) => $page->count() === 20)
        ->call('nextPage')->assertSee('Малая сцена')
        ->assertViewHas('bookings', fn ($page) => $page->count() === 1)
        ->call('previousPage')->assertSee('Страница 2 из 3')
        ->set('search', ' малаЯ ')->assertSee('Малая сцена')->assertDontSee('Большая сцена')
        ->set('search', '')->assertSee('Страница 1 из 3');

    $this->actingAs($user);
    Volt::test('bookings.index')
        ->set('search', 'сцена')->assertSee('Малая сцена')->assertDontSee('Большая сцена')
        ->set('search', 'Большая')->assertSee('Бронирований по этому запросу нет.');
});
