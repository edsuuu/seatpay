<div @class(['open-tab', 'is-pair' => $isClosed]) @if (! $isClosed) wire:poll.4s @endif>
    <article @class(['sheet', 'has-hole', 'has-teeth' => ! $isInside]) aria-label="Comanda">
        <header class="head">
            <h1 class="tab-title">{{ $tableName }}</h1>
            @if ($isInside)
                <p>Você é {{ $guestName }}.</p>
                <details class="friends" wire:ignore.self>
                    <summary>Chamar alguém para a comanda</summary>
                    <p>Código da mesa: <strong class="pin" data-testid="pin">{{ $pinForFriends }}</strong></p>
                    <x-ui.qr :svg="$addressQr" label="QR code da comanda desta mesa" :$address />
                </details>
            @endif
        </header>

        @if ($isClosed)
            <div class="paid-in-full">
                @if ($isPaid)
                    <x-ui.stamp size="big" data-testid="paid-stamp">pago</x-ui.stamp>
                    <p>Conta fechada. Este é o seu recibo, {{ $guestName }}.</p>
                @else
                    <p>O salão encerrou esta comanda sem nada para pagar.</p>
                @endif
            </div>
        @elseif (! $isInside && $isTableOpen)
            <form class="form" wire:submit="join" novalidate>
                <x-ui.notice :message="$notice" />
                <x-ui.field label="Código da mesa" name="pin" wire:model="pin" inputmode="numeric" maxlength="4" autocomplete="off" required />
                <x-ui.field label="Seu apelido" name="nickname" wire:model="nickname" maxlength="20" autocomplete="nickname" required />
                <button class="button button-main" type="submit" wire:loading.attr="disabled" wire:target="join">Entrar na comanda</button>
                <p class="soft">O garçom diz o código de 4 números quando abre a mesa.</p>
            </form>
        @elseif (! $isInside)
            <x-ui.notice message="A mesa ainda não foi aberta. Chame o garçom para pedir." />
        @endif

        @if ($isInside)
            <x-ui.notice :message="$notice" />
        @endif

        @if ($rows !== [])
            @if ($hasDue)
                <a class="to-foot" href="#foot">Ver a conta <span class="money">falta {{ $due }}</span></a>
            @endif
            <ul class="lines" aria-label="Itens da comanda">
                @foreach ($rows as $row)
                    <x-ui.item :$row />
                @endforeach
            </ul>
            @if ($canClaim)
                <p class="soft">Toque num item de outra pessoa para ele passar para o seu canhoto.</p>
            @endif
        @elseif ($isInside)
            <p>Nada pedido ainda. Escolha no cardápio.</p>
        @endif

        <noscript><p class="notice">Para pedir e pagar por aqui é preciso ligar o JavaScript. O cardápio continua aberto para ler.</p></noscript>
    </article>

    @if (! $isClosed)
        <livewire:guest.menu :qr-token="$qrToken" :can-order="$isInside" :key="$isInside ? 'menu-inside' : 'menu-outside'" />
    @endif

    @if ($isInside || $isClosed)
        <livewire:guest.stubs :qr-token="$qrToken" key="stubs" />
    @endif
</div>
