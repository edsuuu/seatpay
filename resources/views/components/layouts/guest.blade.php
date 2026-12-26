@props(['title'])
<x-layouts.base :$title area="guest">
    <main class="guest">
        {{ $slot }}
    </main>
</x-layouts.base>
