<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Room;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    public ?Room $room = null;

    public $name = '';
    public $description = '';
    public $capacity = 4;
    public $price_per_hour = '';
    public $min_hours = 1;
    public $is_active = true;

    public function mount(?Room $room = null)
    {
        if ($room && $room->exists) {
            $this->room = $room;
            $this->name = $room->name;
            $this->description = $room->description;
            $this->capacity = $room->capacity;
            $this->price_per_hour = $room->price_per_hour;
            $this->min_hours = $room->min_hours;
            $this->is_active = $room->is_active;
        }
    }

    public function save()
    {
        $this->validate([
            'name' => 'required|string|max:255|unique:rooms,name' . ($this->room ? ',' . $this->room->id : ''),
            'price_per_hour' => 'required|numeric|min:0',
        ]);

        $data = [
            'name' => $this->name,
            'description' => $this->description,
            'capacity' => $this->capacity,
            'price_per_hour' => $this->price_per_hour,
            'min_hours' => $this->min_hours,
            'is_active' => $this->is_active,
        ];

        if ($this->room) {
            $this->room->update($data);
        } else {
            Room::create($data);
        }

        session()->flash('success', 'Комната успешно сохранена.');
        $this->redirectRoute('rooms.index', navigate: true);
    }

    public function layoutData(): array
    {
        $title = $this->room ? 'Редактировать караоке-рум' : 'Создать караоке-рум';
        return [
            'header' => new HtmlString("<h2 class=\"font-semibold text-xl text-gray-800 leading-tight\">{$title}</h2>"),
        ];
    }
};
?>

<div class="py-12">
    <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm sm:rounded-lg p-6">

            <form wire:submit="save" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700">Название</label>
                    <input type="text" wire:model="name"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                    @error('name') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Описание</label>
                    <textarea wire:model="description" rows="3"
                              class="mt-1 block w-full border-gray-300 rounded-md shadow-sm"></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Вместимость</label>
                    <input type="number" wire:model="capacity"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Цена за час</label>
                    <input type="number" step="0.01" wire:model="price_per_hour"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                    @error('price_per_hour') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Минимум часов</label>
                    <input type="number" wire:model="min_hours"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                </div>

                <div class="flex items-center gap-2">
                    <input type="checkbox" wire:model="is_active" id="is_active"
                           class="rounded border-gray-300">
                    <label for="is_active" class="text-sm text-gray-700">Активен</label>
                </div>

                <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:bg-gray-700 active:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                    Сохранить
                </button>
            </form>

        </div>
    </div>
</div>
