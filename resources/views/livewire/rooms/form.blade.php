<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Room;
use Illuminate\Support\HtmlString;

new #[Layout('layouts.app')] class extends Component
{
    use \Livewire\WithFileUploads;

    public $photo;
    public bool $removePhoto = false;
    public ?Room $room = null;

    public $name = '';
    public $description = '';
    public $capacity = 4;
    public $price_per_hour = '';
    public $is_active = true;

    public function mount(?Room $room = null)
    {
        if ($room && $room->exists) {
            $this->room = $room;
            $this->name = $room->name;
            $this->description = $room->description;
            $this->capacity = $room->capacity;
            $this->price_per_hour = $room->price_per_hour;
            $this->is_active = $room->is_active;
        }
    }

    public function save()
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
        $this->validate([
            'photo' => 'nullable|image|mimes:jpeg,png,webp|max:2048',
            'capacity' => 'required|integer|min:1|max:255',
            'is_active' => 'boolean',
            'description' => 'nullable|string',
            'name' => 'required|string|max:255|unique:rooms,name' . ($this->room ? ',' . $this->room->id : ''),
            'price_per_hour' => 'required|numeric|min:0',
        ]);

        $old = $this->room?->photo_path;
        $path = $this->removePhoto ? null : $old;
        if ($this->photo) {
            $path = $this->photo->store('room-photos', 'local');
            if (!$path) {
                $this->addError('photo','Не удалось сохранить фото.');
                return;
            }
        }

        $data = [
            'photo_path' => $path,
            'name' => $this->name,
            'description' => $this->description,
            'capacity' => $this->capacity,
            'price_per_hour' => $this->price_per_hour,
            'is_active' => $this->is_active,
        ];

        if ($this->room) {
            try {
                $this->room->updateAvailability($data);
            } catch (DomainException $e) {
                if ($path && $path !== $old) {
                    \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
                }
                $this->addError('is_active', $e->getMessage());
                return;
            }
        } else {
            Room::create($data);
        }

        if ($old && $old !== $path) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($old);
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

            <h1>{{ $room ? 'Изменить зал' : 'Новый зал' }}</h1>
            <form wire:submit="save" class="space-y-4">
                <div class="upload">
                    @if($photo && in_array($photo->getMimeType(),['image/jpeg','image/png','image/webp']) && $photo->isPreviewable())
                        <img class="cover" src="{{ $photo->temporaryUrl() }}" alt="Новое фото">
                    @elseif($removePhoto)
                        <x-room-photo />
                    @else
                        <x-room-photo :room="$room" />
                    @endif
                    <label>Фотография зала · JPG, PNG или WebP до 2 МБ
                        <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp">
                    </label>
                    <span wire:loading wire:target="photo">Загрузка…</span>
                    @if($room?->photo_path && !$photo)
                        <label><input type="checkbox" wire:model.live="removePhoto"> Удалить фото при сохранении</label>
                    @endif
                    @error('photo') <p role="alert">{{ $message }}</p> @enderror
                </div>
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

                <div class="flex items-center gap-2">
                    <input type="checkbox" wire:model="is_active" id="is_active"
                           class="rounded border-gray-300">
                    <label for="is_active" class="text-sm text-gray-700">Активен</label>
                </div>

                @error('is_active') <p role="alert">{{ $message }}</p> @enderror
                @error('capacity') <p role="alert">Укажите от 1 до 255 гостей.</p> @enderror
                <button wire:loading.attr="disabled" type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:bg-gray-700 active:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                    Сохранить
                </button>
            </form>

        </div>
    </div>
</div>
