<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    public Booking $booking;

    public function mount(Booking $booking)
    {
        if (!$this->canManageBooking($booking)) {
            abort(403);
        }

        Booking::expirePending();
        $booking->refresh();
        if ($booking->status !== 'active') {
            $this->redirectRoute('booking.index', navigate: true);
            session()->flash('error', 'Срок оплаты истёк или бронь отменена.');
            return;
        }

        if ($booking->payment_status === 'paid') {
            $this->redirectRoute('booking.index', navigate: true);
            session()->flash('success', 'Это бронирование уже оплачено.');
            return;
        }

        $this->booking = $booking->load(['room', 'addons']);
    }

    public function pay()
    {
        if (!$this->canManageBooking($this->booking)) {
            abort(403);
        }

        try {
            DB::transaction(function () {
                $lockedBooking = Booking::where('id', $this->booking->id)->lockForUpdate()->firstOrFail();

                if (!$lockedBooking->canPay()) {
                    throw new RuntimeException('Бронирование нельзя оплатить.');
                }



                $lockedBooking->payment_status = 'paid';
                $lockedBooking->save();
            });
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
            return;
        } catch (\Throwable $e) {
            report($e);
            session()->flash('error', 'Произошла ошибка при обработке платежа. Попробуйте ещё раз.');
            return;
        }

        session()->flash('success', 'Оплата успешно выполнена!');
        $this->redirectRoute('booking.index', navigate: true);
    }

    private function canManageBooking(Booking $booking): bool
    {
        return auth()->user()->hasRole('admin') || $booking->user_id === auth()->id();
    }

    public function layoutData(): array
    {
        return [
            'header' => new HtmlString('<h2 class="font-semibold text-xl text-gray-800 leading-tight">Оплата бронирования</h2>'),
        ];
    }
};
?>

<div class="py-12">
    <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm sm:rounded-lg p-6">
            <h1>Оплата брони</h1>

            <h3 class="text-lg font-semibold mb-4">Детали заказа</h3>

            <div class="space-y-3">
                @if($booking->phone)
                    <p><strong>Телефон для связи:</strong> {{ $booking->phone }}</p>
                @endif
                <p><strong>Комната:</strong> {{ $booking->room->name }}</p>
                <p>
                    <strong>Дата и время:</strong>
                    {{ $booking->starts_at->format('d.m.Y H:i') }} — {{ $booking->ends_at->format('d.m.Y H:i') }}
                </p>
                <p><strong>Статус бронирования:</strong> {{ $booking->status === 'active' ? 'Активна' : 'Отменена' }}</p>
                <p><strong>Дополнительные услуги:</strong></p>

                @forelse ($booking->addons as $addon)
                    <div class="text-sm text-gray-600">{{ $addon->name }} × {{ $addon->pivot->quantity }}</div>
                @empty
                    <p class="text-sm text-gray-500">Нет дополнительных услуг</p>
                @endforelse
            </div>

            <div class="border-t mt-6 pt-4">
                <p class="text-xl font-semibold">Итого: {{ number_format($booking->total_price, 2, '.', ' ') }} ₽</p>
            </div>

            @if (session('error'))
                <div class="mt-4 p-3 bg-red-50 border border-red-200 rounded-md text-red-700">
                    {{ session('error') }}
                </div>
            @endif

            @if ($booking->payment_status === 'paid')
                <p class="mt-6 text-green-600 font-semibold">Бронирование уже оплачено.</p>
            @elseif ($booking->status === 'cancelled')
                <p class="mt-6 text-red-600">Отменённое бронирование нельзя оплатить.</p>
            @else
                <p x-data="{ left: {{ max(0, $booking->created_at->timestamp + 900 - now()->timestamp) }} }"
                   x-init="let timer = setInterval(() => { if (--left <= 0) { clearInterval(timer); location.reload() } },1000)">
                    Учебная оплата · осталось <b x-text="Math.floor(left/60)+':'+String(left%60).padStart(2,'0')"></b>
                </p>
                <button type="button" wire:click="pay" wire:loading.attr="disabled"
                        class="mt-6 w-full bg-gray-800 hover:bg-gray-700 text-white font-semibold py-2 px-4 rounded-md transition">
                    <span wire:loading.remove wire:target="pay">Оплатить {{ number_format($booking->total_price, 2, '.', ' ') }} ₽</span>
                    <span wire:loading wire:target ="pay">Обработка платежа...</span>
                </button>
            @endif

            <a href="{{ route('booking.index') }}" class="inline-block mt-4 text-indigo-600 hover:text-indigo-800">
                Вернуться к бронированиям
            </a>
        </div>
    </div>
</div>
