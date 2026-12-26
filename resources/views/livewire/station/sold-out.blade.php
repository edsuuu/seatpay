<div class="board" wire:poll.10s>
    <header class="wall-head">
        <h2>{{ $stationName }}</h2>
        <x-ui.station-links :$stations />
        <a class="button" href="{{ $boardUrl }}">Voltar para os pedidos</a>
    </header>
    <section class="sheet has-hole has-teeth sold-out" aria-labelledby="sold-out">
        <h3 class="tab-title" id="sold-out">Acabou?</h3>
        <p>O que for marcado aqui aparece esgotado no cardápio de quem está na mesa.</p>
        <x-ui.notice :message="$notice" />
        @if ($items->isEmpty())
            <p>Esta estação ainda não tem item no cardápio.</p>
        @else
            <ul class="lines">
                @foreach ($items as $item)
                    <li class="line" wire:key="item-{{ $item->id }}" data-testid="station-item">
                        <span class="line-name">
                            {{ $item->name }}
                            @if (! $item->is_available)
                                <x-ui.stamp size="small">esgotado</x-ui.stamp>
                            @endif
                        </span>
                        @if ($item->is_available)
                            <button class="button" type="button" wire:key="sell-out-{{ $item->id }}" wire:click="markSoldOut({{ $item->id }})" wire:loading.attr="disabled" data-focus="item-{{ $item->id }}" aria-label="Esgotou: {{ $item->name }}">Esgotou</button>
                        @else
                            <button class="button" type="button" wire:key="restock-{{ $item->id }}" wire:click="markAvailable({{ $item->id }})" wire:loading.attr="disabled" data-focus="item-{{ $item->id }}" aria-label="Voltou: {{ $item->name }}">Voltou</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
