<article class="tab" wire:poll.4s>
    <header class="tab-head">
        <h1 class="tab-title">{{ $tableName }}</h1>
        @if ($isInside)
            <p class="soft">Você é {{ $guestName }}. Código para os amigos: <strong data-testid="pin">{{ $pinForFriends }}</strong></p>
        @endif
    </header>

    @if ($isPaid)
        <p class="stamp" data-testid="paid-stamp">pago</p>
        <p>A comanda fechou com {{ $paidTotal }} pagos. Nenhuma cobrança real: o pagamento é simulado.</p>
    @elseif (! $isInside && $isTableOpen)
        <form class="form" wire:submit="join">
            <label class="field">
                <span>Código da mesa</span>
                <input type="text" inputmode="numeric" maxlength="4" autocomplete="off" wire:model="pin" required>
            </label>
            <label class="field">
                <span>Seu apelido</span>
                <input type="text" maxlength="20" autocomplete="nickname" wire:model="nickname" required>
            </label>
            @foreach ($errors->all() as $message)
                <p class="notice" role="alert">{{ $message }}</p>
            @endforeach
            <x-notice :message="$notice" />
            <button class="button button-main" type="submit">Entrar na comanda</button>
        </form>
    @elseif (! $isInside)
        <p class="notice">A mesa ainda não foi aberta. Chame o garçom para pedir.</p>
    @endif

    @if ($rows !== [])
        <ul class="lines" aria-label="Itens da comanda">
            @foreach ($rows as $row)
                <li class="line" wire:key="row-{{ $row['key'] }}" data-testid="tab-item">
                    <span class="line-name">
                        {{ $row['quantity'] }} {{ $row['name'] }}
                        @if ($row['detail'] !== '')
                            <small>{{ $row['detail'] }}</small>
                        @endif
                        <small class="status" data-testid="status">{{ $row['statusLabel'] }}</small>
                    </span>
                    <abbr class="mark" title="{{ $row['owner'] }}">{{ $row['mark'] }}</abbr>
                    <span class="line-price">{{ $row['total'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    @if (! $isPaid)
        <livewire:guest.menu :qr-token="$qrToken" :can-order="$isInside" :key="$isInside ? 'menu-inside' : 'menu-outside'" />
    @endif

    @if ($isInside)
        <livewire:guest.stubs :qr-token="$qrToken" key="stubs" />
    @endif
</article>
