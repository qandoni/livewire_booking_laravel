@props(['room' => null, 'preview' => null])
@php
    $src = $preview;
    if (!$src && $room?->hasPhoto()) {
        $src = route('rooms.photo', [$room, 'v' => md5($room->photo_path)]);
    }
    $alt = $room?->name ?? 'Новое фото зала';
@endphp
@if($src)
    <div class="room-photo" x-data>
        <button type="button" class="photo-open" aria-label="Увеличить фото: {{ $alt }}"
                aria-haspopup="dialog" x-on:click="$refs.viewer.showModal()">
            <img class="cover" alt="{{ $alt }}" src="{{ $src }}">
            <span aria-hidden="true">⤢ Увеличить</span>
        </button>
        <dialog class="photo-viewer" x-ref="viewer" wire:ignore.self aria-label="{{ $alt }}"
                x-on:click.self="$refs.viewer.close()">
            <button type="button" x-on:click="$refs.viewer.close()">Закрыть ×</button>
            <img src="{{ $src }}" alt="{{ $alt }}">
        </dialog>
    </div>
@else
    <div class="missing cover">
        <svg width="40" height="40" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
            <rect x="3" y="5" width="26" height="22" rx="5"/>
            <circle cx="11" cy="12" r="2.5"/><path d="M4 23l7-5 4 3 7-8 7 8"/>
        </svg>
        Фото отсутствует
    </div>
@endif
