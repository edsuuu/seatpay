<div class="open-tab is-pair is-centered">
    <section class="sheet has-hole has-teeth">
        <h1 class="tab-title">Pix simulado</h1>
        <p>Esta tela faz o papel do aplicativo do banco.</p>
        <x-ui.simulated />
    </section>
    <section class="sheet has-teeth is-right">
        <p>Valor</p>
        <p class="amount">{{ $amount }}</p>
        <x-ui.notice :message="$notice" />
        @if ($isPending)
            <button class="button button-main" type="button" wire:click="approve" wire:loading.attr="disabled">Pagar no simulador</button>
            <button class="button" type="button" wire:click="decline" wire:loading.attr="disabled">Recusar como o banco faria</button>
        @else
            <p><x-ui.stamp wire:key="stamp-{{ $stamp }}">{{ $stamp }}</x-ui.stamp></p>
            <p>{{ $explanation }}</p>
        @endif
    </section>
</div>
