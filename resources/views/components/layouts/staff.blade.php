@props(['title'])
<x-layouts.base :$title :area="Str::before(Route::currentRouteName(), '.')">
    <header class="post">
        <h1>{{ $title }}</h1>
        @if (Auth::user()?->isManager())
            <nav class="post-switch" aria-label="Trocar de posto">
                @foreach (['station.board' => 'Cozinha e bar', 'floor.tables' => 'Salão', 'cashier.sessions' => 'Caixa', 'manage.menu' => 'Cardápio', 'manage.reports' => 'Relatórios', 'manage.house' => 'Casa'] as $route => $label)
                    <a href="{{ route($route) }}" @if (Route::is($route)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="button" type="submit">Sair</button>
        </form>
    </header>
    <main class="staff">
        {{ $slot }}
    </main>
</x-layouts.base>
