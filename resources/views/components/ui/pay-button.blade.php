@props(['action'])
<button type="button" {{ $attributes->class(['button', 'button-main']) }} wire:click="{{ $action }}" wire:loading.attr="disabled" wire:target="{{ $action }}">
    <span wire:loading.remove wire:target="{{ $action }}">{{ $slot }}</span>
    <span wire:loading wire:target="{{ $action }}">Um instante…</span>
</button>
