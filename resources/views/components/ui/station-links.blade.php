@props(['stations'])
@if ($stations !== [])
    <nav class="station-links" aria-label="Estações">
        @foreach ($stations as $station)
            <a href="{{ $station['url'] }}" @if ($station['isCurrent']) aria-current="true" @endif>{{ $station['name'] }}</a>
        @endforeach
    </nav>
@endif
