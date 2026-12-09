<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Booking;
use App\Models\Room;
use App\Models\Addon;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    public ?Booking $booking = null;

    public $room_id;
    public $starts_at = '';
    public $ends_at = '';
    public $addons = [];

    public function mount(?Booking $booking = null)
    {
        if ($booking && $booking->exists) {
            if ($booking->status !== 'active' || $booking->payment_status === 'paid') {
                $this->redirectRoute('booking.index', navigate: true);
                return;
            }
            $this->booking = $booking;
            $this->room_id = $booking->room_id;
            $this->starts_at = $booking->starts_at->format('Y-m-d\TH:i');
            $this->ends_at = $booking->ends_at->format('Y-m-d\TH:i');

            foreach ($booking->addons as $addon) {
                $this->addons[$addon->id] = $addon->pivot->quantity;
            }
        } else {
            $firstRoom = Room::where('is_active', true)->first();
            if ($firstRoom) {
                $this->room_id = $firstRoom->id;
            }
        }
    }

    public function with(): array
    {
        return [
            'rooms' => Room::where('is_active', true)->get(),
            'availableAddons' => Addon::where('is_active', true)->orderBy('sort_order')->get(),
        ];
    }

    public function save()
    {
        if ($this->booking && ($this->booking->status !== 'active' || $this->booking->payment_status === 'paid')) {
            $this->addError('booking', 'Это бронирование нельзя редактировать.');
            return;
        }

        $startsAt = Carbon::parse($this->starts_at);
        $endsAt = Carbon::parse($this->ends_at);

        if ($endsAt <= $startsAt) {
            $this->addError('ends_at', 'Конец должен быть позже начала.');
            return;
        }

        if ($startsAt->minute % 30 !== 0 || $endsAt->minute % 30 !== 0) {
            $this->addError('starts_at', 'Время должно быть ЧЧ:00 или ЧЧ:30.');
            return;
        }

        $room = Room::where('is_active', true)->findOrFail($this->room_id);
        $hours = $startsAt->diffInMinutes($endsAt) / 60;

        if ($hours < $room->min_hours) {
            $this->addError('ends_at', 'Длительность брони не может быть меньше минимального времени комнаты.');
            return;
        }

        try {
            $booking = DB::transaction(function () use ($room, $startsAt, $endsAt, $hours) {
                $total = $hours * $room->price_per_hour;

                if ($this->booking) {
                    $lockedBooking = Booking::where('id', $this->booking->id)->lockForUpdate()->firstOrFail();
                    if ($lockedBooking->status !== 'active' || $lockedBooking->payment_status !== 'pending') {
                        throw new RuntimeException('Бронирование нельзя редактировать.');
                    }
                    $booking = $lockedBooking;
                } else {
                    $booking = new Booking();
                    $booking->user_id = auth()->id();
                    $booking->status = 'active';
                    $booking->payment_status = 'pending';
                }

                $booking->room_id = $room->id;
                $booking->starts_at = $startsAt;
                $booking->ends_at = $endsAt;

                $syncData = [];
                foreach ($this->addons as $addonId => $quantity) {
                    $quantity = (int) $quantity;
                    if ($quantity < 1) continue;

                    $addon = Addon::where('is_active', true)->findOrFail($addonId);
                    $syncData[$addon->id] = [
                        'quantity' => $quantity,
                        'price_at_booking' => $addon->price,
                    ];
                    $total += $addon->price * $quantity;
                }

                $booking->total_price = $total;
                $booking->save();

                if ($this->booking) {
                    $booking->addons()->sync($syncData);
                } else {
                    $booking->addons()->attach($syncData);
                }

                return $booking;
            });
        } catch (RuntimeException $e) {
            $this->addError('booking', $e->getMessage());
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->addError('booking', 'Не удалось сохранить бронирование.');
            return;
        }

        session()->flash('success', $this->booking ? 'Бронирование обновлено.' : 'Бронирование создано.');
        $this->redirectRoute('booking.payment', $booking, navigate: true);
    }

    public function layoutData(): array
    {
        $title = $this->booking ? 'Редактировать бронь' : 'Новая бронь';
        return [
            'header' => new HtmlString("<h2 class=\"font-semibold text-xl text-gray-800 leading-tight\">{$title}</h2>"),
        ];
    }
};
?>

<div class="py-12">
    <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm sm:rounded-lg p-6">
            @if ($errors->any())
                <div class="mb-4 text-red-600">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form wire:submit="save" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700">Рум</label>
                    <select wire:model="room_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                        @foreach ($rooms as $room)
                            <option value="{{ $room->id }}">{{ $room->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Начало</label>
                    <input type="datetime-local" wire:model="starts_at" step="1800"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Конец</label>
                    <input type="datetime-local" wire:model="ends_at" step="1800"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Допуслуги</label>
                    @foreach ($availableAddons as $addon)
                        <div class="flex items-center gap-3 mb-2">
                            <input type="number" wire:model="addons.{{ $addon->id }}" min="0"
                                   class="w-16 border-gray-300 rounded-md shadow-sm">
                            <span class="text-sm text-gray-700">{{ $addon->name }} — {{ $addon->price }} ₽</span>
                        </div>
                    @endforeach
                </div>

                <div class="flex gap-4">
                    <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:bg-gray-700 active:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                        Сохранить
                    </button>
                    <a href="{{ route('booking.index') }}" class="px-4 py-2 rounded-md text-gray-700 hover:underline">Отмена</a>
                </div>
            </form>
        </div>
    </div>
</div>
