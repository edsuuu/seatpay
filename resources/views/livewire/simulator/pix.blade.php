<section class="tab">
    <h1 class="tab-title">Pix simulado</h1>
    <p class="notice">Pagamento simulado: nada é cobrado de verdade.</p>
    <p class="amount">{{ $amount }}</p>
    <x-notice :message="$notice" />
    @if ($isApproved)
        <p class="stamp">pago</p>
        <p>Pode voltar para a comanda.</p>
    @elseif ($isPending)
        <button class="button button-main" type="button" wire:click="approve" wire:loading.attr="disabled">Pagar no simulador</button>
    @else
        <p>Este Pix venceu.</p>
    @endif
</section>
