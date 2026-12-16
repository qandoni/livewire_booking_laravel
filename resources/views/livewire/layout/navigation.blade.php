<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>
<nav class="menu">
    <a class="brand" href="/">Encore</a>
    <a @class(['current'=>request()->is('rooms*', '/') && !request()->routeIs('rooms.archive')]) href="/rooms">Залы</a>
    @auth
        <a @class(['current'=>request()->is('bookings*')]) href="/bookings">Бронирования</a>
        @role('admin')
            <a @class(['current'=>request()->routeIs('rooms.archive')]) href="{{ route('rooms.archive') }}">Архив</a>
            <a @class(['current'=>request()->is('addons*')]) href="/addons">Услуги</a>
            <a @class(['current'=>request()->is('statistics*')]) href="/statistics">Статистика</a>
        @endrole
        <a @class(['current'=>request()->is('profile*')]) href="/profile">{{ auth()->user()->name }}</a>
        <button wire:click="logout">Выйти</button>
    @else
        <a href="/login">Войти</a>
        <a class="cta" href="/register">Регистрация</a>
    @endauth
</nav>
