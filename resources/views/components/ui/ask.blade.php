@props(['summary', 'action', 'model', 'button'])
{{-- Uma ação que pede motivo: abre no lugar, sem janela. --}}
<details {{ $attributes->class(['ask']) }} wire:ignore.self>
    <summary class="button">{{ $summary }}</summary>
    <form class="ask-form" wire:submit="{{ $action }}" novalidate>
        <x-ui.field label="Motivo" :name="$model" maxlength="140" autocomplete="off" wire:model="{{ $model }}" />
        <button class="button button-main" type="submit" wire:loading.attr="disabled" wire:target="{{ $action }}">{{ $button }}</button>
    </form>
</details>
