<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Room;
use App\Models\Booking;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    public function with(): array
    {
        $query = Room::query();

        if (!auth()->user()->hasRole('admin')) {
            $query->where('is_active', true);
        }

        return [
            'rooms' => $query->get(),
        ];
    }

    public function delete($roomId)
    {
        $room = Room::findOrFail($roomId);

        if (Booking::where('room_id', $room->id)->exists()) {
            session()->flash('error', 'Невозможно удалить комнату, так как на нее существует бронь');
            return;
        }

        $room->delete();
        session()->flash('success', 'Комната удалена.');
    }

    public function layoutData(): array
    {
        return [
            'header' => new HtmlString('<h2 class="font-semibold text-xl text-gray-800 leading-tight">Караоке-румы</h2>'),
        ];
    }
};
?>

<div class="py-12">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm sm:rounded-lg p-6">

            @if (session('error'))
                <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-md">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('success'))
                <div class="mb-4 p-3 bg-green-100 text-green-700 rounded-md">
                    {{ session('success') }}
                </div>
            @endif

            @role('admin')
            <a href="{{ route('rooms.create') }}"
               class="inline-block mb-4 bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700">
                Создать
            </a>
            @endrole

            @if ($rooms->isEmpty())
                <p class="text-gray-500">Караоке-рум пока нет.</p>
            @else
                <table class="w-full text-left">
                    <thead>
                    <tr class="border-b">
                        <th class="py-2">Название</th>
                        <th>Описание</th>
                        <th>Вместимость</th>
                        <th>Цена/ч</th>
                        <th>Мин. ч.</th>

                        @role('admin')
                        <th>Статус</th>
                        <th></th>
                        @endrole
                    </tr>
                    </thead>

                    <tbody>
                    @foreach ($rooms as $room)
                        <tr class="border-b">
                            <td class="py-2">{{ $room->name }}</td>
                            <td>{{ $room->description }}</td>
                            <td>{{ $room->capacity }}</td>
                            <td>{{ $room->price_per_hour }} ₽</td>
                            <td>{{ $room->min_hours }}</td>

                            @role('admin')
                            <td>
                                @if ($room->is_active)
                                    <span class="text-green-600">Активен</span>
                                @else
                                    <span class="text-gray-400">Скрыт</span>
                                @endif
                            </td>

                            <td class="space-x-2">
                                <a href="{{ route('rooms.edit', $room) }}"
                                   class="text-indigo-600 hover:underline">
                                    Редактировать
                                </a>

                                <button type="button"
                                        wire:click="delete({{ $room->id }})"
                                        wire:confirm="Удалить рум?"
                                        class="text-red-600 hover:underline">
                                    Удалить
                                </button>
                            </td>
                            @endrole
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif

        </div>
    </div>
</div>
