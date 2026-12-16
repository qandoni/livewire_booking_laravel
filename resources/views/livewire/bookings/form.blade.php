<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Booking;
use App\Models\Room;
use App\Phone;
use App\Models\Addon;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;

new #[Layout('layouts.app')] class extends Component
{
    public ?Booking $booking = null;

    public ?string $phone = null;
    public $room_id;
    public string $date = '';
    public string $time = '';
    public $minutes = Room::DURATION_MINUTES[0];
    public array $addons = [];

    public function mount(?Booking $booking = null)
    {
        if ($booking?->exists) {
            abort_unless(auth()->user()->hasRole('admin') || $booking->user_id === auth()->id(),403);
            if (!$booking->canPay()) {
                return $this->redirectRoute('booking.index');
            }
            $this->booking = $booking;
            $this->phone = $booking->phone;
            $this->room_id = $booking->room_id;
            $this->date = $booking->starts_at->copy()->subHours(2)->toDateString();
            $this->time = $booking->starts_at->format('H:i');
            $this->minutes = (int)$booking->starts_at->diffInMinutes($booking->ends_at);
            if (!in_array($this->minutes, Room::DURATION_MINUTES, true)) {
                $this->minutes = Room::DURATION_MINUTES[0];
                $this->time = "";
            }
            $this->addons = $booking->addons->modelKeys();
        } else {
            $room = Room::where('is_active',true)->when(request('room'),fn($q)=>$q->whereKey(request()->integer('room')))->firstOrFail();
            $this->phone = auth()->user()->phone;
            $this->room_id = $room->id;
            $this->date = today()->toDateString();
        }
    }

    public function updated($field)
    {
        if (in_array($field,['room_id','minutes','date'])) $this->time = '';
    }

    private const STEP = 30;
    private const CLEANUP = 15;

    // Дата сеанса — день открытия зала, даже для начала в полночь.
    private function availableSlots(Room $room, bool $lock = false): array
    {
        $open = CarbonImmutable::parse($this->date)->setTime(12, 0);
        $close = $open->addDay()->setTime(2, 0);
        $duration = (int) $this->minutes;
        $busy = $room->bookings()->where('status', 'active')
            ->where('ends_at', '>', $open->subMinutes(self::CLEANUP))
            ->where('starts_at', '<', $close->addMinutes(self::CLEANUP))
            ->when($this->booking, fn ($q) => $q->whereKeyNot($this->booking->id))
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get(['starts_at', 'ends_at'])
            ->map(fn ($b) => [
                $b->starts_at->subMinutes(self::CLEANUP),
                $b->ends_at->addMinutes(self::CLEANUP),
            ]);

        $slots = [];
        $last = $close->subMinutes($duration);
        $candidates = [];
        for ($start = $open; $start <= $last; $start = $start->addMinutes(self::STEP)) {
            $candidates[] = $start;
        }

        // Добавляем границы свободных окон без округления до получаса.
        foreach ($busy as [$before, $after]) {
            $candidates[] = $after->toImmutable();
            $candidates[] = $before->toImmutable()->subMinutes($duration);
        }
        sort($candidates);
        foreach ($candidates as $start) {
            if ($start < $open || $start > $last) {
                continue;
            }
            $end = $start->addMinutes($duration);
            if ($start->isFuture() && !$busy->contains(fn ($range) => $range[0] < $end && $range[1] > $start)) {
                $slots[$start->format('H:i')] = [$start, $end];
            }
        }

        return $slots;
    }

    public function with(): array
    {
        Booking::expirePending();
        $rooms = Room::where('is_active',true)->get();
        $room = $rooms->find($this->room_id);
        $services = Addon::where('is_active',true)->orderBy('sort_order')->get();
        $slots = [];
        if ($room && validator(['date'=>$this->date],['date'=>'required|date_format:Y-m-d|after_or_equal:today'])->passes()
            && in_array($this->minutes, Room::DURATION_MINUTES)) {
            $slots = $this->availableSlots($room);
        }
        $total = (float)$this->minutes/60 * $room?->price_per_hour + $services->whereIn('id',$this->addons)->sum('price');
        return compact('rooms','room','services','slots','total');
    }

    public function save()
    {
        $this->phone = Phone::normalize($this->phone);
        $this->validate([
            'phone' => [$this->booking ? 'nullable' : 'required', Phone::RULE],
            'room_id'=>'required|integer',
            'date'=>'required|date_format:Y-m-d',
            'time'=>'required|date_format:H:i',
            'minutes'=>['required', 'integer', \Illuminate\Validation\Rule::in(Room::DURATION_MINUTES)],
            'addons.*'=>'integer|distinct|exists:addons,id',
        ], [
            'phone.required' => 'Укажите номер телефона для бронирования.',
            'phone.regex' => Phone::ERROR,
        ]);
        Booking::expirePending();
        $hours = $this->minutes/60;
        try {
            $booking = DB::transaction(function () use ($hours) {
                $room = Room::where('is_active',true)->lockForUpdate()->findOrFail($this->room_id);
                $slot = $this->availableSlots($room, lock: true)[$this->time] ?? null;
                if (!$slot) {
                    throw new DomainException('Интервал недоступен. Выберите другое время.');
                }
                [$startsAt, $endsAt] = $slot;
                $total = $hours * $room->price_per_hour;

                if ($this->booking) {
                    $lockedBooking = Booking::where('id', $this->booking->id)->lockForUpdate()->firstOrFail();
                    if (!$lockedBooking->canPay()) {
                        throw new DomainException('Бронирование нельзя редактировать.');
                    }
                    $booking = $lockedBooking;
                } else {
                    $booking = new Booking();
                    $booking->user_id = auth()->id();
                    $booking->phone = $this->phone;
                    auth()->user()->newQuery()->whereKey(auth()->id())->whereNull('phone')
                        ->update(['phone' => $this->phone]);
                    $booking->status = 'active';
                    $booking->payment_status = 'pending';
                }

                $booking->room_id = $room->id;
                $booking->starts_at = $startsAt;
                $booking->ends_at = $endsAt;

                $syncData = [];
                foreach ($this->addons as $addonId) {
                    $quantity = 1;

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
        } catch (DomainException $e) {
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

}; ?>
<form class="club" wire:submit="save">
    <article class="pad">
        <x-room-photo :room="$room" />
        <h2>{{ $this->booking ? 'Изменить бронь' : 'Новая бронь' }}</h2>
        <div class="filters">
            <label>Зал<select wire:model.live="room_id">
                @foreach($rooms as $r)
                    <option value="{{ $r->id }}">{{ $r->name }} · {{ $r->price_per_hour }} ₽/ч</option>
                @endforeach
            </select></label>
            <label>Дата<input type="date" min="{{ today()->toDateString() }}" wire:model.live="date"></label>
            <label>Длительность<select wire:model.live="minutes">
                @foreach(Room::DURATION_MINUTES as $m)
                    <option value="{{ $m }}">{{ $m/60 }} ч</option>
                @endforeach
            </select></label>
        </div>
        <h3>Выберите время начала</h3>
        <div class="times" wire:poll.30s>
            @forelse($slots as $from=>[$start, $end])
                <button type="button" style="{{ $from === '00:00' ? 'grid-column:span 2' : '' }}" aria-pressed="{{ $time === $from ? 'true':'false' }}" wire:click="$set('time','{{ $from }}')">{{ $from === '00:00' ? '00:00 · '.$start->format('d.m') : $from }}</button>
            @empty
                Нет свободных интервалов. Измените дату или длительность.
            @endforelse
        </div>
        @if(isset($slots[$time]))
            <p aria-live="polite">Начало в {{ $time }} ({{ $slots[$time][0]->format('d.m') }}) · Окончание в {{ $slots[$time][1]->format('H:i') }} ({{ $slots[$time][1]->format('d.m') }})</p>
        @endif
        @if($services->count())
            <h3>Дополнительные услуги</h3>
            @foreach($services as $service)
                <label class="line"><span><input type="checkbox" wire:model.live="addons" value="{{ $service->id }}"> {{ $service->name }}</span> +{{ $service->price }} ₽</label>
            @endforeach
        @endif
        @if(!$booking)
            <div class="filters">
                <label>Телефон для связи
                    <input type="tel" wire:model="phone" autocomplete="tel" placeholder="+7 900 123-45-67" required>
                </label>
            </div>
            @if(!auth()->user()->phone)
                <p>При создании брони этот номер сохранится в профиле.</p>
            @else
                <p>Если изменить номер здесь, он изменится только для этой брони.</p>
            @endif
        @elseif($booking->phone)
            <p>Телефон для связи · {{ $booking->phone }}</p>
        @endif
        <p>На оплату даётся 15 минут с момента создания брони.</p>
        <strong role="alert">{{ $errors->first() }}</strong>
        <div class="line"><b>Итого {{ number_format($total,2,',',' ') }} ₽</b>
            <button class="cta" @disabled(!isset($slots[$time]))>К оплате</button>
        </div>
    </article>
</form>
