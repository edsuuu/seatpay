@props(['action', 'id' => null, 'cents', 'amount', 'name'])
{{-- Dois botões por canhoto; o valor vai no nome para quem ouve a tela. --}}
<div class="receive">
    @foreach (['cash' => 'Dinheiro', 'card' => 'Maquininha'] as $method => $label)
        <button class="button" type="button" wire:click="{{ $action }}({{ is_null($id) ? '' : "{$id}, " }}'{{ $method }}', {{ $cents }})" wire:loading.attr="disabled" wire:target="receiveTable, receiveStub, receiveShare" aria-label="{{ $label }}: {{ $name }}, {{ $amount }}">{{ $label }}</button>
    @endforeach
</div>
