@props(['row'])
<li wire:key="row-{{ $row['key'] }}" data-testid="tab-item" data-hold="{{ $row['hold'] }}" @if (! is_null($row['focus'])) data-focus="{{ $row['focus'] }}" tabindex="-1" @endif>
    @if ($row['canClaim'])
        <button type="button" class="line claim" wire:click="claim({{ $row['unitId'] }}, {{ $row['ownerId'] }})" wire:loading.attr="disabled" wire:target="claim">
            <x-ui.item-cells :$row />
            <span class="visually-hidden">. Tocar para ser seu.</span>
        </button>
    @else
        <div @class(['line', 'is-canceled' => $row['status'] === 'canceled'])>
            <x-ui.item-cells :$row />
        </div>
    @endif
</li>
