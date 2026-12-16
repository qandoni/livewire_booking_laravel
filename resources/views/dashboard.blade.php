<x-app-layout>
    <section class="club">
        <div class="hero"><small>Личный кабинет</small><h1>{{ auth()->user()->name }}</h1><div class="record"></div></div>
        <div class="cards">
            <a class="pad panel" href="/rooms"><h2>Выбрать зал ↗</h2>Цены, фотографии и свободное время</a>
            <a class="pad panel" href="/bookings"><h2>Мои брони ↗</h2>Оплата, отмена и история посещений</a>
        </div>
    </section>
</x-app-layout>
