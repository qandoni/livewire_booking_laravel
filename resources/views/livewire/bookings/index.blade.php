<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Booking;
use App\Models\Room;
use Livewire\WithPagination;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        Booking::expirePending();
        $isAdmin = auth()->user()->hasRole('admin');
        $query = Booking::with(['room', 'addons']);

        if ($isAdmin) {
            $query->with('user');
        } else {
            $query->where('user_id', auth()->id());
        }

        $term = trim($this->search);
        if ($term !== '') {
            // SQLite LIKE не учитывает регистр кириллицы корректно.
            $roomIds = Room::pluck('name', 'id')
                ->filter(fn ($name) => mb_stripos($name, $term) !== false)
                ->keys();
            $query->where(function ($matches) use ($roomIds, $term, $isAdmin) {
                $matches->whereIn('room_id', $roomIds);
                if ($isAdmin && preg_match('/^[+0-9()\s-]+$/', $term)) {
                    $digits = preg_replace('/\D/', '', \App\Phone::normalize($term) ?? '');
                    if ($digits !== '') {
                        $matches->orWhere('phone', 'like', '%'.$digits.'%');
                    }
                }
            });
        }

        $query->orderBy('status')->orderByDesc('starts_at')->orderByDesc('id');
        $bookings = $isAdmin ? $query->paginate(20) : $query->get();

        return [
            'bookings' => $bookings,
            'isAdmin' => $isAdmin,
        ];
    }

    public function cancel($bookingId)
    {
        Booking::expirePending();
        $booking = Booking::findOrFail($bookingId);

        if (!$this->canManageBooking($booking)) {
            abort(403);
        }

        if ($booking->status !== 'active' || $booking->starts_at->isPast()) {
            session()->flash('error', 'Отмена недоступна.');
            return;
        }

        Booking::whereKey($booking->id)->where('status','active')->update(['status'=>'cancelled']);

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

<div wire:poll.15s class="py-12">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm sm:rounded-lg p-6">
            <h1>Бронирования</h1>

            <div class="filters">
                <label>Поиск по названию зала{{ $isAdmin ? ' или телефону' : '' }}
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $isAdmin ? 'Название зала или номер телефона' : 'Введите название зала' }}">
                </label>
                @if ($search !== '')
                    <button type="button" wire:click="$set('search', '')" class="text-indigo-600">Сбросить</button>
                @endif
                <a href="{{ route('rooms.index') }}"
               class="inline-block bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700">
                    Новая бронь
                </a>
            </div>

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
                <p class="text-gray-500">{{ trim($search) === '' ? 'Броней пока нет.' : 'Бронирований по этому запросу нет.' }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                        <tr class="border-b">
                            @if ($isAdmin)
                                <th class="py-2 pr-4">Заказчик</th>
                            @endif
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
                            <tr wire:key="booking-{{ $booking->id }}" class="border-b align-top {{ $booking->status === 'cancelled' ? 'text-gray-400' : '' }}">
                                @if ($isAdmin)
                                    <td class="py-3 pr-4">{{ $booking->user->name }}
                                        @if($booking->phone)
                                            <a class="block whitespace-nowrap text-indigo-600" href="tel:{{ $booking->phone }}">{{ $booking->phone }}</a>
                                        @else
                                            <small class="block">Телефон не указан</small>
                                        @endif
                                    </td>
                                @endif
                                <td class="py-3 pr-4">{{ $booking->room->name }}
                                    @if(!$isAdmin && $booking->phone)
                                        <small class="block whitespace-nowrap">{{ $booking->phone }}</small>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 whitespace-nowrap">{{ $booking->starts_at->format('d.m.Y H:i') }}</td>
                                <td class="py-3 pr-4 whitespace-nowrap">{{ $booking->ends_at->format('d.m.Y H:i') }}</td>
                                <td class="py-3 pr-4 whitespace-nowrap">{{ number_format($booking->total_price, 2, '.', ' ') }} ₽</td>
                                <td class="py-3 pr-4">{{ match($booking->status) { 'expired'=>'Срок оплаты истёк', 'cancelled'=>'Отменена', default=>$booking->ends_at->isPast() ? 'Завершена' : 'Активна' } }}</td>
                                <td class="py-3 pr-4 whitespace-nowrap">
                                    @if ($booking->payment_status === 'paid')
                                        <span class="text-green-600">Оплачено</span>
                                    @elseif ($booking->status === 'active')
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
                                    @if ($booking->status === 'active' && $booking->starts_at->isFuture())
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

            @if ($isAdmin && ($bookings->hasPages() || $bookings->currentPage() > 1))
                <nav aria-label="Страницы бронирований" class="line">
                    <button type="button" class="cta" wire:click="previousPage" @disabled($bookings->onFirstPage())>← Назад</button>
                    <span aria-live="polite">
                        Страница {{ $bookings->currentPage() }} из {{ $bookings->lastPage() }} · Всего {{ $bookings->total() }}
                    </span>
                    <button type="button" class="cta" wire:click="nextPage" @disabled(!$bookings->hasMorePages())>Далее →</button>
                </nav>
            @endif
        </div>
    </div>
</div>
