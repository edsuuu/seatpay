@props(['title'])
<x-layouts.base :title="$title">
    <header class="post">
        <h1>{{ $title }}</h1>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="button" type="submit">Sair</button>
        </form>
    </header>
    <main class="staff">
        {{ $slot }}
    </main>
</x-layouts.base>
