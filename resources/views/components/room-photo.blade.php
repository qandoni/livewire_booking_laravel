@props(['room'=>null])
@if($room?->hasPhoto())
    <img class="cover" alt="{{ $room->name }}" src="{{ route('rooms.photo', [$room, 'v'=>md5($room->photo_path)]) }}">
@else
    <div class="missing cover">
        <svg width="40" height="40" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
            <rect x="3" y="5" width="26" height="22" rx="5"/>
            <circle cx="11" cy="12" r="2.5"/><path d="M4 23l7-5 4 3 7-8 7 8"/>
        </svg>
        Фото отсутствует
    </div>
@endif
