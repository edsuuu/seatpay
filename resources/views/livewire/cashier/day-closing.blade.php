<div class="closing">
    <section class="sheet has-hole has-teeth" aria-labelledby="closing" wire:poll.4s>
        <p><a class="back" href="{{ route('cashier.sessions') }}">Voltar para as comandas</a></p>
        <h2 class="tab-title" id="closing" data-focus="closing" tabindex="-1">Fechar o dia</h2>
        <x-ui.notice :message="$notice" />
        <p>{{ $waiting === 1 ? '1 comanda fechada espera' : "{$waiting} comandas fechadas esperam" }} este fechamento.</p>
        @if ($blockers !== [])
            <h3>Ainda impede</h3>
            <ul class="lines">
                @foreach ($blockers as $blocker)
                    <li class="blocker" wire:key="blocker-{{ $loop->index }}" data-testid="blocker">{{ $blocker }}</li>
                @endforeach
            </ul>
            <button class="button" type="button" wire:key="reconcile" wire:click="reconcile" wire:loading.attr="disabled" wire:target="reconcile">Conferir pagamentos agora</button>
        @elseif ($waiting === 0)
            <p>Nada para fechar agora.</p>
        @endif
        @if ($canClose)
            <button class="button button-main" type="button" wire:key="close" wire:click="close" wire:confirm="Fechar o dia agora? As comandas que abrirem depois ficam para o próximo fechamento." wire:loading.attr="disabled" wire:target="close">Fechar o dia</button>
        @endif
    </section>
    @if (! is_null($tape))
        <section class="closing-last" aria-labelledby="last-tape">
            <h2 class="on-wall" id="last-tape" data-focus="tape" tabindex="-1">Último fechamento</h2>
            <x-ui.tape :$tape wire:key="tape-{{ $tape['id'] }}" />
        </section>
    @endif
</div>
