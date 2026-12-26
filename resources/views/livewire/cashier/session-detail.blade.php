<div class="detail" wire:poll.4s>
    <section class="sheet has-hole" aria-labelledby="detail">
        <p><a class="back" href="{{ route('cashier.sessions') }}">Voltar para as comandas</a></p>
        <h2 class="tab-title" id="detail">{{ $tableName }}</h2>
        @if ($people !== '')
            <p>{{ $people }}</p>
        @endif
        <x-ui.notice :message="$notice" />

        <h3 data-focus="items" tabindex="-1">Itens</h3>
        @if ($rows === [])
            <p>Nada pedido ainda.</p>
        @else
            <ul class="lines">
                @foreach ($rows as $row)
                    <x-ui.staff-item :$row />
                @endforeach
            </ul>
        @endif

        @if ($payments !== [])
            <h3 data-focus="payments" tabindex="-1">Pagamentos</h3>
            <ul class="lines">
                @foreach ($payments as $payment)
                    <li class="payment" wire:key="payment-{{ $payment['id'] }}" data-testid="payment" data-status="{{ $payment['status'] }}">
                        <span class="line-name">{{ $payment['who'] }}, {{ $payment['method'] }}, {{ $payment['at'] }}</span>
                        <span class="line-price">{{ $payment['amount'] }}</span>
                        <p class="payment-more">
                            <x-ui.stamp size="small" wire:key="payment-stamp-{{ $payment['status'] }}">{{ $payment['statusLabel'] }}</x-ui.stamp>
                            @if ($payment['reason'] !== '')
                                <span>{{ $payment['reason'] }}</span>
                            @endif
                        </p>
                        @if ($payment['canCheck'] || $payment['canCancel'] || $payment['canRefund'])
                            <div class="staff-item-tools">
                                @if ($payment['canCheck'])
                                    <button class="button" type="button" wire:click="checkPayment({{ $payment['id'] }})" wire:loading.attr="disabled" wire:target="checkPayment">Conferir agora</button>
                                @endif
                                @if ($payment['canCancel'])
                                    <button class="button" type="button" wire:click="cancelPayment({{ $payment['id'] }})" wire:loading.attr="disabled" wire:target="cancelPayment">Cancelar o Pix</button>
                                @endif
                                @if ($payment['canRefund'])
                                    <x-ui.ask summary="Estornar" action="refund({{ $payment['id'] }})" model="reasons.payment-{{ $payment['id'] }}" button="Estornar {{ $payment['amount'] }}" wire:key="refund-{{ $payment['id'] }}" />
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <footer class="foot">
        <section class="sheet" aria-labelledby="bill">
            <h3 id="bill" data-focus="foot" tabindex="-1">A conta</h3>
            <x-ui.totals :$total :$paid :$inProgress :$due />
            @if (! $isOpen)
                <p class="paid-in-full">
                    <x-ui.stamp>{{ $isPaid ? 'pago' : 'fechada' }}</x-ui.stamp>
                    <span>Comanda fechada.</span>
                </p>
            @elseif ($canClose)
                <button class="button" type="button" wire:click="close" wire:confirm="Fechar a comanda de {{ $tableName }}?" wire:loading.attr="disabled" wire:target="close">Fechar a comanda</button>
            @elseif ($dueCents > 0)
                <div class="receive-all">
                    <p>Receber a mesa toda, <strong class="money">{{ $due }}</strong></p>
                    <x-ui.receive action="receiveTable" :cents="$dueCents" :amount="$due" name="a mesa toda" />
                </div>
            @endif
        </section>
        @if (count($stubs) > 1)
            <ul class="stubs" aria-label="Canhotos em aberto">
                @foreach ($stubs as $stub)
                    <x-ui.stub :name="$stub['name']" :hint="$stub['hint']" :amount="$stub['amount']" wire:key="{{ $stub['key'] }}">
                        <x-ui.receive :action="$stub['action']" :id="$stub['id']" :cents="$stub['cents']" :amount="$stub['amount']" :name="$stub['name']" />
                    </x-ui.stub>
                @endforeach
            </ul>
        @endif
    </footer>
</div>
