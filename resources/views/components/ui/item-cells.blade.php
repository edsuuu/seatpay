@props(['row'])
<span>{{ $row['quantity'] }}</span>
<span class="line-name">{{ $row['name'] }}</span>
@if ($row['mark'] !== '')
    <span @class(['mark', 'is-mine' => $row['isMine'], 'is-free' => $row['canClaim']])>
        <span aria-hidden="true">{{ $row['mark'] }}</span>
        <span class="visually-hidden">{{ $row['isMine'] ? 'seu' : "de {$row['owner']}" }}</span>
    </span>
@else
    <span @class(['mark', 'is-free' => $row['canClaim']])>
        <span aria-hidden="true">?</span>
        <span class="visually-hidden">sem dono</span>
    </span>
@endif
<span class="line-price">{{ $row['total'] }}</span>
<span class="line-more">
    @if ($row['detail'] !== '')
        <span class="line-note">{{ $row['detail'] }}</span>
    @endif
    <x-ui.stamp size="small" wire:key="stamp-{{ $row['status'] }}" data-testid="status">{{ $row['statusLabel'] }}</x-ui.stamp>
    @if ($row['holdLabel'] !== '')
        <span><x-dynamic-component :component="$row['hold'] === 'paid' ? 'icon.check' : ($row['hold'] === 'split' ? 'icon.scissors' : 'icon.lock')" /> {{ $row['holdLabel'] }}</span>
    @endif
</span>
