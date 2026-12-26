<section @class(['sheet', 'order', 'is-right', 'has-teeth']) aria-label="Pedir" wire:poll.4s.visible>
    <details class="menu" wire:ignore.self @if ($startsOpen) open @endif>
        <summary data-focus="menu"><h2>{{ $canOrder ? 'Pedir' : 'Cardápio' }}</h2></summary>
        <x-ui.courses :$categories :$canOrder :$maxQuantity :$noticeAt :$notice />
    </details>

    @if ($noticeAt === 'cart')
        <x-ui.notice :message="$notice" />
    @endif

    @if ($wasSent)
        <p class="notice" role="status" tabindex="-1" data-focus="sent"><x-icon.check /> <span>Pedido enviado. Cada item mostra na comanda como está.</span></p>
    @endif

    <x-ui.cart :$cart :$canSend :$cartCount :$cartTotal :$maxQuantity />
</section>
