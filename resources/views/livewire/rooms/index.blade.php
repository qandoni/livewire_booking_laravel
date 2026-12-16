<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Room;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    #[\Livewire\Attributes\Locked]
    public bool $archive = false;

    public function mount(): void
    {
        $this->archive = request()->routeIs('rooms.archive');
    }

    public string $search = '';
    public $guests = '';
    public $budget = '';

    public function with(): array
    {
        abort_if($this->archive && !auth()->user()?->hasRole('admin'), 403);
        $query = Room::where('is_active', !$this->archive);

        return [
            'rooms' => $query->where('capacity', '>=', (int)$this->guests)
                ->when(is_numeric($this->budget), fn($q) => $q->where('price_per_hour', '<=', (float)$this->budget))
                ->orderBy('price_per_hour')->get()
                ->filter(fn($room) => mb_stripos($room->name.' '.$room->description, trim($this->search)) !== false),
        ];
    }

    public function delete(int $roomId): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
        $this->resetErrorBag();
        $room = Room::findOrFail($roomId);
        try {
            $room->updateAvailability(['is_active' => false]);
            session()->flash('success', 'Зал перемещён в архив.');
        } catch (DomainException $e) {
            $this->addError("room.$roomId", $e->getMessage());
        }
    }

    public function restore(int $roomId): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
        Room::where('is_active', false)->findOrFail($roomId)->update(['is_active' => true]);
        session()->flash('success', 'Зал восстановлен и доступен для бронирования.');
    }

    public function layoutData(): array
    {
        return [
            'header' => new HtmlString('<h2 class="font-semibold text-xl text-gray-800 leading-tight">Караоке-румы</h2>'),
        ];
    }
};
?>
<section class="club">
    <div class="hero">
        <small>КАРАОКЕ-КЛУБ &nbsp; / &nbsp; ENCORE</small>
        <h1>{{ $archive ? 'Архив залов' : 'Выберите свой зал' }}</h1>
        <div class="record" aria-hidden="true"></div>
    </div>
    <div class="filters searchbar">
            <label>Поиск<input wire:model.live.debounce.300ms="search" placeholder="Название или описание"></label>
            <label>Гостей<input type="number" min="1" wire:model.live="guests" placeholder="Любое число"></label>
            <label>Цена до, ₽/ч<input type="number" min="0" wire:model.live="budget" placeholder="Без ограничений"></label>
            <a href="{{ route($archive ? 'rooms.archive' : 'rooms.index') }}">Сбросить</a>
    </div>
    <div class="line"><h2>{{ $archive ? 'Скрытые залы' : 'Залы' }} <sup>{{ $rooms->count() }}</sup></h2>
    @role('admin')
        @if($archive)
            <a href="/rooms">← К активным залам</a>
        @else
            <a class="cta" href="/rooms/create">+ Добавить зал</a>
        @endif
    @endrole
    </div>
    {{ session('error') }} {{ session('success') }}
    <div class="cards">
        @forelse($rooms as $room)
            <article wire:key="room-{{ $room->id }}">
                <x-room-photo :room="$room" />
                <div class="pad">
                    <small>До {{ $room->capacity }} гостей · 2, 4 или 6 ч</small>
                    <h2>{{ $room->name }}</h2>
                    <p>{{ mb_strlen($room->description ?? '') > 80 ? rtrim(mb_substr($room->description, 0, 79)).'…' : $room->description }}</p>
                    <div class="line">
                        <b>{{ number_format($room->price_per_hour, fmod($room->price_per_hour,1) ? 2 : 0, ',', ' ') }} ₽/ч</b>
                        @if($room->is_active)
                            <a class="cta" href="{{ route('booking.create',['room'=>$room->id]) }}">Забронировать</a>
                        @else
                            Скрыт из каталога
                        @endif
                    </div>
                    @role('admin')
                        <div class="line">
                            <a href="/rooms/{{ $room->id }}/edit">Изменить</a>
                            @if($room->is_active)
                                <button wire:confirm="Переместить зал в архив? Фото и история броней сохранятся." wire:click="delete({{ $room->id }})">В архив</button>
                            @else
                                <button class="text-indigo-600" wire:click="restore({{ $room->id }})">Восстановить</button>
                            @endif
                        </div>
                        @error('room.'.$room->id)
                            <div role="alert" class="mt-4 rounded-md bg-red-50 border border-red-200 p-3 text-sm">
                                <strong>{{ $message }}</strong>
                                <a class="block mt-2" href="{{ route('booking.index') }}">Открыть бронирования →</a>
                            </div>
                        @enderror
                    @endrole
                </div>
            </article>
        @empty
            {{ $archive && !$search && !$guests && !$budget ? 'В архиве пока нет залов.' : 'Залов по этим условиям нет. Попробуйте изменить фильтры.' }}
        @endforelse
    </div>
</section>
