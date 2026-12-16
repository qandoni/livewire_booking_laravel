<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Addon;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    public ?Addon $addon = null;

    public $name = '';
    public $description = '';
    public $price = '';
    public $sort_order = 0;
    public $is_active = true;

    public function mount(?Addon $addon = null)
    {
        if ($addon && $addon->exists) {
            $this->addon = $addon;
            $this->name = $addon->name;
            $this->description = $addon->description;
            $this->price = $addon->price;
            $this->sort_order = $addon->sort_order;
            $this->is_active = $addon->is_active;
        }
    }

    public function save()
    {
        $this->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
        ]);

        $data = [
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];

        if ($this->addon) {
            $this->addon->update($data);
        } else {
            Addon::create($data);
        }

        session()->flash('success', 'Допуслуга сохранена.');
        $this->redirectRoute('addons.index', navigate: true);
    }

    public function layoutData(): array
    {
        $title = $this->addon ? 'Редактировать допуслугу' : 'Создать допуслугу';
        return [
            'header' => new HtmlString("<h2 class=\"font-semibold text-xl text-gray-800 leading-tight\">{$title}</h2>"),
        ];
    }
};
?>

<div class="py-12">
    <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm sm:rounded-lg p-6">
            <h1>{{ $addon ? 'Изменить услугу' : 'Новая услуга' }}</h1>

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
                    <label class="block text-sm font-medium text-gray-700">Цена</label>
                    <input type="number" step="0.01" wire:model="price"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                    @error('price') <p class="text-red-600 text-sm mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Порядок вывода</label>
                    <input type="number" wire:model="sort_order"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                    <p class="text-xs text-gray-500 mt-1">Меньше — выше в списке</p>
                </div>

                <div class="flex items-center gap-2">
                    <input type="checkbox" wire:model="is_active" id="is_active"
                           class="rounded border-gray-300">
                    <label for="is_active" class="text-sm text-gray-700">Активна</label>
                </div>

                <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:bg-gray-700 active:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                    Сохранить
                </button>
            </form>

        </div>
    </div>
</div>
