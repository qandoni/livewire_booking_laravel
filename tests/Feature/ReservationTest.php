<?php

use App\Models\Addon;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

it('reserves an interval and releases expired holds', function () {
    $room = Room::create(['name' => 'Studio', 'price_per_hour' => 500]);
    $this->get('/')->assertOk()->assertSee('Studio');
    $this->get('/bookings/create?room='.$room->id)->assertRedirect(route('login'));
    $user = User::factory()->create();
    $this->actingAs($user);
    $addon = Addon::create(['name' => 'Tea', 'price' => 120]);
    Volt::test('bookings.form')->set('phone', '+79001234567')->set('date', today()->addDays(2)->toDateString())
        ->set('minutes', 90)->set('time', '18:00')->call('save')->assertHasErrors('minutes');
    $room->forceFill(['min_hours' => 6])->save();
    $this->get('/bookings/create')->assertSee('2 ч')->assertSee('4 ч')->assertSee('6 ч');
    $create = fn () => Volt::test('bookings.form')->set('phone', '+79001234567')->set('date', today()->addDays(2)->toDateString())->set('time', '18:00')->set('addons', [(string) $addon->id])->call('save');
    Volt::test('bookings.form')->set('phone', '+79001234567')->set('date', today()->addDays(2)->toDateString())
        ->assertSeeHtml('>18:00</button>')->set('time', '18:00')->assertSee('Окончание в 20:00');
    $create()->assertHasNoErrors();
    Volt::test('bookings.form')->set('phone', '+79001234567')->set('date', today()->addDays(2)->toDateString())
        ->assertDontSeeHtml('>17:30</button>')->assertDontSeeHtml('>18:00</button>')->assertDontSeeHtml('>20:00</button>')
        ->assertSeeHtml('>20:15</button>')->assertDontSeeHtml('>16:00</button>')->assertSeeHtml('>15:45</button>');
    foreach (['16:00', '20:00'] as $time) {
        Volt::test('bookings.form')->set('phone', '+79001234567')->set('date', today()->addDays(2)->toDateString())
            ->set('time', $time)->call('save')->assertHasErrors('booking');
    }
    $booking = Booking::sole();
    $create()->assertHasErrors('booking');
    $this->get(route('booking.payment', $booking))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('booking.edit', $booking))->assertForbidden();
    $this->actingAs($user);
    $this->travel(15)->minutes();
    $this->get('/bookings')->assertOk()->assertDontSee('Заказчик');
    expect($booking->refresh()->status)->toBe('expired');
    $create()->assertHasNoErrors();
    $booking = Booking::latest('id')->first();
    Volt::test('bookings.payment', ['booking' => $booking])->call('pay');
    expect($booking->refresh()->payment_status)->toBe('paid');
    $this->get('/statistics')->assertForbidden();
    $user->assignRole(Role::create(['name' => 'admin']));
    $this->get('/bookings')->assertOk()->assertSee('Заказчик')->assertSee($user->name);
    $this->get('/statistics')->assertOk()->assertSee('1 120,00');
    Volt::test('bookings.index')->call('cancel', $booking->id);
    expect($booking->refresh()->status)->toBe('cancelled');
});

it('uploads a room photo and restores the placeholder', function () {
    Storage::fake('local');
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => 'admin']));
    $this->actingAs($admin);
    $this->get('/rooms/create')->assertOk()->assertSee('Фото отсутствует')->assertDontSee('Минимум часов');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $photo = UploadedFile::fake()->createWithContent('room.png', $png);
    Volt::test('rooms.form')->set('name', 'Solo')->set('price_per_hour', 1200)
        ->set('photo', $photo)->call('save')->assertHasNoErrors();
    $room = Room::sole();
    $this->get(route('rooms.photo', $room))->assertOk();
    $this->get('/rooms')->assertDontSee('Фото отсутствует');
    Volt::test('rooms.form', ['room' => $room])->set('removePhoto', true)->call('save')->assertHasNoErrors();
    $this->get('/rooms')->assertSee('Фото отсутствует');
});

it('limits bookings to the opening day from noon to 02:00 the following day', function () {
    Room::create(['name' => 'Клуб', 'price_per_hour' => 500]);
    $this->actingAs(User::factory()->create());
    $date = today()->addDays(2);
    $form = fn () => Volt::test('bookings.form')->set('phone', '+79001234567')->set('date', $date->toDateString());
    $form()->assertSeeHtml('>12:00</button>')->assertDontSeeHtml('>12:15</button>')->assertSeeHtml('>12:30</button>')
        ->assertDontSeeHtml('>11:45</button>')->assertViewHas('slots', fn ($slots) => count($slots) === 25)
        ->set('minutes', 240)->assertViewHas('slots', fn ($slots) => array_key_last($slots) === '22:00')
        ->set('minutes', 360)->assertViewHas('slots', fn ($slots) => array_key_last($slots) === '20:00');
    foreach (['11:45', '12:05', '00:15', '03:00'] as $time) {
        $form()->set('time', $time)->call('save')->assertHasErrors('booking');
    }
    $form()->set('minutes', 240)->set('time', '22:15')->call('save')->assertHasErrors('booking');
    $form()->set('time', '00:00')->call('save')->assertHasNoErrors();
    $booking = Booking::sole();
    expect($booking->starts_at->equalTo($date->copy()->addDay()))->toBeTrue()
        ->and($booking->ends_at->equalTo($date->copy()->addDay()->addHours(2)))->toBeTrue();
    Volt::test('bookings.form', ['booking' => $booking])->assertSet('date', $date->toDateString())
        ->assertSet('time', '00:00')->call('save')->assertHasNoErrors();
    $form()->set('time', '21:45')->call('save')->assertHasNoErrors();
});

it('offers the first cleaned slot and archives rooms without losing history', function () {
    $room = Room::create(['name' => 'Зал Альфа', 'price_per_hour' => 700, 'photo_path' => 'room-photos/alpha.png']);
    $admin = User::factory()->create();
    $admin->assignRole(Role::create(['name' => 'admin']));
    $this->actingAs($admin);
    $date = today()->addDays(2)->toDateString();
    Volt::test('bookings.form')->set('phone', '+79001234567')->set('date', $date)->set('time', '13:30')->call('save')->assertHasNoErrors();
    Volt::test('bookings.form')->set('phone', '+79001234567')->set('date', $date)
        ->assertDontSeeHtml('>15:30</button>')->assertSeeHtml('>15:45</button>')
        ->set('time', '15:45')->call('save')->assertHasNoErrors();
    $catalog = Volt::test('rooms.index')->call('delete', $room->id)
        ->assertSee('Зал нельзя скрыть')->assertSee('15:30');
    expect($room->refresh()->is_active)->toBeTrue();
    Volt::test('rooms.form', ['room' => $room])->set('is_active', false)->call('save')->assertHasErrors('is_active');
    $this->travel(16)->minutes();
    $catalog->call('delete', $room->id)->assertDontSee('Зал Альфа')->assertDontSee('Восстановить');
    $this->get('/rooms/archive')->assertOk()->assertSee('Зал Альфа')->assertSee('Восстановить');
    expect($room->refresh()->is_active)->toBeFalse()
        ->and($room->photo_path)->toBe('room-photos/alpha.png')
        ->and($room->bookings()->count())->toBe(2);
    $this->actingAs(User::factory()->create())->get('/rooms')->assertDontSee('Зал Альфа');
    $this->get('/rooms/archive')->assertForbidden();
    $this->actingAs($admin);
    Volt::test('rooms.index')->call('restore', $room->id);
    expect($room->refresh()->is_active)->toBeTrue();
});

it('keeps booking phone numbers independent from later profile changes', function () {
    Room::create(['name' => 'Джаз', 'price_per_hour' => 1000]);
    $user = User::factory()->create();
    $this->actingAs($user);
    $form = Volt::test('bookings.form')->set('date', today()->addDays(2)->toDateString())->set('time', '18:00');
    $form->call('save')->assertHasErrors('phone')
        ->set('phone', '123')->call('save')->assertHasErrors('phone')
        ->set('phone', '8 (900) 123-45-67')->call('save')->assertHasNoErrors();
    expect($user->refresh()->phone)->toBe('+79001234567');
    Volt::test('profile.update-profile-information-form')->set('phone', '+7 900 111 22 33')
        ->call('updateProfileInformation')->assertHasNoErrors();
    Volt::test('bookings.form')->assertSet('phone', '+79001112233');
    expect(Booking::sole()->phone)->toBe('+79001234567');
    $other = User::factory()->create(['phone' => '+79001234567']);
    $this->actingAs($other)->get('/bookings')->assertDontSee('Джаз');
    $other->assignRole(Role::create(['name' => 'admin']));
    Volt::test('bookings.index')->set('search', '8 900 123-45-67')->assertSee('Джаз')
        ->set('search', '+79001112233')->assertDontSee('Джаз');
});

it('limits room previews to 80 characters including the ellipsis', function () {
    $text = str_repeat('Я', 80);
    $room = Room::create(['name' => 'Зал', 'price_per_hour' => 500, 'description' => $text]);
    $this->get('/rooms')->assertSee($text);
    $room->update(['description' => $text.'!']);
    $this->get('/rooms')->assertSee(str_repeat('Я', 79).'…')->assertDontSee($text);
    expect($room->refresh()->description)->toBe($text.'!');
});
