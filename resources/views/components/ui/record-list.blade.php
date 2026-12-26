@props(['records', 'type', 'action', 'empty'])
@if ($records === [])
    <p>{{ $empty }}</p>
@else
    <ul class="lines">
        @foreach ($records as $record)
            <li wire:key="{{ $action }}-{{ $record['id'] }}">
                <button class="record" type="button" data-focus="{{ $type }}-{{ $record['id'] }}" wire:click="{{ $action }}({{ $record['id'] }})">
                    <span class="line-name">{{ $record['name'] }}</span>
                    @if (($record['price'] ?? $record['detail']) !== '')
                        <span class="record-detail">{{ $record['price'] ?? $record['detail'] }}</span>
                    @endif
                    @if ($record['mark'] !== '')
                        <x-ui.stamp size="small">{{ $record['mark'] }}</x-ui.stamp>
                    @endif
                </button>
            </li>
        @endforeach
    </ul>
@endif
