@props(['name', 'amount', 'hint' => '', 'state' => 'open'])
<li {{ $attributes->class(['stub']) }} data-testid="stub" data-state="{{ $state }}">
    <h3 class="stub-name">{{ $name }}</h3>
    @if ($hint !== '')
        <p class="stub-hint">{{ $hint }}</p>
    @endif
    <p class="stub-amount" data-testid="stub-amount">{{ $amount }}</p>
    @if ($state === 'paid')
        <x-ui.stamp size="small" wire:key="stub-stamp-paid">pago</x-ui.stamp>
    @elseif ($state === 'paying')
        <p class="stub-hint">pagando…</p>
    @elseif ($state === 'refunding')
        <p class="stub-hint">em estorno</p>
    @endif
    {{ $slot }}
</li>
