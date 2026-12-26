@props(['row', 'delivers' => false])
<li class="staff-item" wire:key="row-{{ $row['key'] }}" data-testid="tab-item" data-hold="{{ $row['hold'] }}">
    <div @class(['line', 'is-canceled' => $row['status'] === 'canceled'])>
        <x-ui.item-cells :$row />
    </div>
    @if ($row['canCancel'] || ($delivers && $row['canDeliver']))
        <div class="staff-item-tools">
            @if ($delivers && $row['canDeliver'])
                <button class="button" type="button" wire:key="deliver-{{ $row['key'] }}" wire:click="deliver({{ $row['orderId'] }}, {{ $row['line'] }})" wire:loading.attr="disabled" wire:target="deliver" aria-label="Entregue: {{ $row['name'] }}">Entregue</button>
            @endif
            @if ($row['canCancel'])
                <x-ui.ask summary="Cancelar um" action="cancelItem({{ $row['unitId'] }})" model="reasons.item-{{ $row['unitId'] }}" button="Cancelar 1 {{ $row['name'] }}" wire:key="cancel-{{ $row['unitId'] }}" />
            @endif
        </div>
    @endif
</li>
