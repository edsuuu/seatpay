<div wire:poll.4s>
    <x-ui.notice :message="$notice" />

    <section aria-labelledby="to-deliver">
        <h2 id="to-deliver">Para levar</h2>
        @if ($rows === [])
            <p>Nada pronto agora.</p>
        @else
            <ul class="lines">
                @foreach ($rows as $row)
                    <li class="line" wire:key="row-{{ $row['orderId'] }}-{{ $row['line'] }}" data-testid="to-deliver">
                        <span class="line-name">
                            {{ $row['quantity'] }} {{ $row['name'] }}
                            <small>{{ $row['table'] }}, {{ $row['nickname'] }}</small>
                        </span>
                        <button class="button" type="button" wire:click="deliver({{ $row['orderId'] }}, {{ $row['line'] }})" aria-label="Entregue: {{ $row['name'] }}, {{ $row['table'] }}">Entregue</button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section aria-labelledby="tables">
        <h2 id="tables">Mesas</h2>
        <ul class="grid">
            @foreach ($tables as $table)
                <li class="tab" wire:key="table-{{ $table['id'] }}" data-testid="table">
                    <h3 class="tab-title">{{ $table['name'] }}</h3>
                    @if ($table['isOpen'])
                        <p>aberta, código <strong data-testid="pin">{{ $table['pin'] }}</strong></p>
                        <p class="soft">{{ $table['people'] === '' ? 'ninguém entrou ainda' : $table['people'] }}</p>
                        <p>total {{ $table['total'] }}, falta {{ $table['due'] }}</p>
                        @if ($table['isPaying'])
                            <p class="notice">pagando</p>
                        @endif
                    @else
                        <p>livre</p>
                        <button class="button button-main" type="button" wire:click="open({{ $table['id'] }})">Abrir mesa</button>
                    @endif
                    <a class="button" href="{{ $table['url'] }}">Endereço do QR</a>
                </li>
            @endforeach
        </ul>
    </section>
</div>
