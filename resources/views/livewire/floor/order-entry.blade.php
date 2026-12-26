<div class="order-entry">
    <section class="sheet has-hole has-teeth" aria-labelledby="order-title">
        <p><a class="back" href="{{ route('floor.tables.show', $tableId) }}">Voltar para a mesa</a></p>
        <h2 class="tab-title" id="order-title" data-focus="menu" tabindex="-1">{{ $tableName }}</h2>
        @if (! $canOrder)
            <x-ui.notice message="A mesa está livre. Abra a mesa antes de lançar o pedido." />
        @else
            <p>O que for lançado aqui fica no canhoto da mesa, sem dono.</p>
        @endif

        <x-ui.courses :$categories :$canOrder :$maxQuantity :$noticeAt :$notice />

        @if ($noticeAt === 'cart')
            <x-ui.notice :message="$notice" />
        @endif
        <x-ui.cart :$cart :$canSend :$cartCount :$cartTotal :$maxQuantity />
    </section>
</div>
