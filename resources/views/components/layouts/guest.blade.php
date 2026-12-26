@props(['title'])
<x-layouts.base :title="$title">
    <main class="guest">
        {{ $slot }}
    </main>
</x-layouts.base>
