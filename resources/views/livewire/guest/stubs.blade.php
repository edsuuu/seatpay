<footer class="stub" @if ($isPaying) wire:poll.2s="checkPayment" @else wire:poll.4s @endif>
    <x-notice :message="$notice" />

    @if ($isPaying)
        <div data-testid="paying">
            <h2>Pagando {{ $paymentAmount }}</h2>
            <p class="notice">Pagamento simulado: nada é cobrado de verdade.</p>
            @if (is_null($pixCode))
                <p>Gerando o Pix…</p>
            @else
                <div class="qr" role="img" aria-label="QR code do Pix simulado">{!! $pixQr !!}</div>
                <a class="button button-main" href="{{ $pixCode }}" target="_blank" rel="noopener">Abrir o Pix simulado</a>
            @endif
        </div>
    @endif

    @if ($hasBill)
        <dl class="totals">
            <div><dt>Total</dt><dd data-testid="total">{{ $total }}</dd></div>
            <div><dt>Pago</dt><dd data-testid="paid">{{ $paid }}</dd></div>
            <div><dt>Em andamento</dt><dd data-testid="in-progress">{{ $inProgress }}</dd></div>
            <div><dt>Falta</dt><dd data-testid="due">{{ $due }}</dd></div>
        </dl>
    @endif

    @if ($someoneIsPaying)
        <p>Outra pessoa da mesa está pagando.</p>
    @endif

    @if (! $isPaying && $dueCents > 0)
        <button class="button button-main" type="button" wire:click="payTable({{ $dueCents }})" wire:loading.attr="disabled" wire:target="payTable">Pagar a mesa toda, {{ $due }}</button>
    @endif
</footer>
