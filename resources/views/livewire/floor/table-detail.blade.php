<div @class(['desk', 'is-single' => is_null($session)]) wire:poll.4s>
    <section @class(['sheet', 'has-hole', 'has-teeth']) aria-labelledby="table-name">
        <p><a class="back" href="{{ route('floor.tables') }}">Voltar para as mesas</a></p>
        <h2 class="tab-title" id="table-name">{{ $tableName }}</h2>
        <x-ui.notice :message="$notice" />

        @if (is_null($session))
            <p>Mesa livre. Ao abrir, aparece o código que as pessoas digitam para entrar.</p>
            <button class="button button-main" type="button" wire:key="open" wire:click="open" wire:loading.attr="disabled" wire:target="open">Abrir mesa</button>
        @else
            <div class="pin-box">
                <p id="pin-label">Código para entrar</p>
                <p class="big-pin" data-testid="pin" data-focus="pin" tabindex="-1" aria-describedby="pin-label">{{ $session['pin'] }}</p>
                @if ($session['isEntryLocked'])
                    <p class="problem">Entrada bloqueada por erros demais. Gere outro código.</p>
                @endif
                <button class="button" type="button" wire:key="renew-pin" wire:click="renewPin({{ $session['id'] }})" wire:loading.attr="disabled" wire:target="renewPin">Gerar outro código</button>
            </div>

            <h3 data-focus="people" tabindex="-1">Quem entrou</h3>
            @if ($session['people'] === [])
                <p>Ninguém entrou ainda.</p>
            @else
                <ul class="lines">
                    @foreach ($session['people'] as $id => $nickname)
                        <li class="line person" wire:key="guest-{{ $id }}" data-testid="person">
                            <span class="line-name">{{ $nickname }}</span>
                            <button class="button" type="button" wire:click="removeGuest({{ $session['id'] }}, {{ $id }})" wire:confirm="Remover {{ $nickname }} da comanda? O aparelho deixa de pedir e de pagar, e o código da mesa muda. O que já foi pedido continua na conta." aria-label="Remover {{ $nickname }}">Remover</button>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif

        <details class="fold" wire:ignore.self>
            <summary>Mostrar o QR da mesa</summary>
            <x-ui.qr :svg="$addressQr" label="QR code de {{ $tableName }}" />
            <p><a class="back" href="{{ $address }}" data-testid="table-address">Endereço do QR</a></p>
        </details>
    </section>

    @if (! is_null($session))
        <section class="sheet has-teeth" aria-labelledby="items" wire:key="session-{{ $session['id'] }}">
            <a class="button button-main" href="{{ route('floor.tables.order', $tableId) }}">Lançar pedido</a>
            <h3 id="items" data-focus="items" tabindex="-1">Itens da comanda</h3>
            @if ($session['rows'] === [])
                <p>Nada pedido ainda.</p>
            @else
                <ul class="lines">
                    @foreach ($session['rows'] as $row)
                        <x-ui.staff-item :$row delivers />
                    @endforeach
                </ul>
                <x-ui.totals :total="$session['total']" :paid="$session['paid']" :in-progress="$session['inProgress']" :due="$session['due']" />
            @endif
            @if ($session['canClose'])
                <button class="button" type="button" wire:click="close({{ $session['id'] }})" wire:confirm="Fechar {{ $tableName }} sem consumo?" wire:loading.attr="disabled" wire:target="close">Fechar mesa sem consumo</button>
            @endif
        </section>
    @endif
</div>
