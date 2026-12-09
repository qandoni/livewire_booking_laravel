<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Booking;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    public function with(): array
    {
        $query = Booking::with(['room', 'addons', 'user']);

        if (!auth()->user()->hasRole('admin')) {
            $query->where('user_id', auth()->id());
        }

        $bookings = $query->get()->sortBy([
            ['status', 'asc'],
            ['starts_at', 'desc'],
        ]);

        return [
            'bookings' => $bookings,
        ];
    }

    public function cancel($bookingId)
    {
        $booking = Booking::findOrFail($bookingId);

        if (!$this->canManageBooking($booking)) {
            abort(403);
        }

        if ($booking->status !== 'active') {
            session()->flash('error', 'Это бронирование уже отменено.');
            return;
        }

        $booking->status = 'cancelled';
        $booking->save();

        session()->flash('success', 'Бронирование отменено.');
    }

    private function canManageBooking(Booking $booking): bool
    {
        return auth()->user()->hasRole('admin') || $booking->user_id === auth()->id();
    }

    public function layoutData(): array
    {
        return [
            'header' => new HtmlString('<h2 class="font-semibold text-xl text-gray-800 leading-tight">Мои брони</h2>'),
        ];
    }
};
?>

<div class="py-12">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm sm:rounded-lg p-6">

            <a href="{{ route('booking.create') }}"
               class="inline-block mb-4 bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700">
                Новая бронь
            </a>

            @if (session('success'))
                <div class="mb-4 rounded-md bg-green-50 border border-green-200 p-3 text-sm text-green-700">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="mb-4 rounded-md bg-red-50 border border-red-200 p-3 text-sm text-red-700">
                    {{ session('error') }}
                </div>
            @endif

            @if ($bookings->isEmpty())
                <p class="text-gray-500">Броней пока нет.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                        <tr class="border-b">
                            <th class="py-2 pr-4">Заказчик</th>
                            <th class="pr-4">Комната</th>
                            <th class="pr-4">Начало</th>
                            <th class="pr-4">Конец</th>
                            <th class="pr-4">Сумма</th>
                            <th class="pr-4">Статус</th>
                            <th class="pr-4">Оплата</th>
                            <th class="pr-4">Допуслуги</th>
                            <th>Действия</th>
                        </tr>
                        </thead>

                        <tbody>
                        @foreach ($bookings as $booking)
                            <tr class="border-b align-top {{ $booking->status === 'cancelled' ? 'text-gray-400' : '' }}">
                                <td class="py-3 pr-4">{{ $booking->user->name }}</td>
                                <td class="py-3 pr-4">{{ $booking->room->name }}</td>
                                <td class="py-3 pr-4 whitespace-nowrap">{{ $booking->starts_at->format('d.m.Y H:i') }}</td>
                                <td class="py-3 pr-4 whitespace-nowrap">{{ $booking->ends_at->format('d.m.Y H:i') }}</td>
                                <td class="py-3 pr-4 whitespace-nowrap">{{ number_format($booking->total_price, 2, '.', ' ') }} ₽</td>
                                <td class="py-3 pr-4">{{ $booking->status === 'active' ? 'Активна' : 'Отменена' }}</td>
                                <td class="py-3 pr-4 whitespace-nowrap">
                                    @if ($booking->payment_status === 'paid')
                                        <span class="text-green-600">Оплачено</span>
                                    @else
                                        <span class="text-yellow-600">Ожидает оплаты</span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4">
                                    @forelse ($booking->addons as $addon)
                                        <div class="text-sm whitespace-nowrap">{{ $addon->name }} × {{ $addon->pivot->quantity }}</div>
                                    @empty
                                        <span class="text-gray-400">Нет</span>
                                    @endforelse
                                </td>
                                <td class="py-3">
                                    @if ($booking->status === 'active')
                                        @if ($booking->user_id === auth()->id())
                                            @if ($booking->payment_status === 'pending')
                                                <a href="{{ route('booking.payment', $booking) }}" class="block mb-2 text-indigo-600 hover:text-indigo-800">Оплатить</a>
                                            @else
                                                <span class="block mb-2 text-green-600">Оплачено</span>
                                            @endif
                                        @endif

                                        @if ($booking->payment_status === 'pending')
                                            <a href="{{ route('booking.edit', $booking) }}" class="block mb-2 text-indigo-600 hover:text-indigo-800">Редактировать</a>
                                        @endif

                                        <button type="button"
                                                wire:click="cancel({{ $booking->id }})"
                                                wire:confirm="Вы действительно хотите отменить бронирование?"
                                                class="text-red-600 hover:text-red-800">
                                            Отменить
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
