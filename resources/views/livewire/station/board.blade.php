<div wire:poll.3s>
    <h2 class="station-name">{{ $stationName }}</h2>
    <x-ui.notice :message="$notice" />

    @if ($tickets === [])
        <p>Nenhum pedido esperando.</p>
    @else
        <ol class="rail" tabindex="0" aria-label="Pedidos, do mais antigo para o mais novo">
            @foreach ($tickets as $ticket)
                <li class="tab ticket" wire:key="ticket-{{ $ticket['orderId'] }}" data-testid="ticket">
                    <h3 class="tab-title">{{ $ticket['table'] }}</h3>
                    <p @class(['soft', 'late' => $ticket['isLate']])>{{ $ticket['nickname'] }}, há {{ $ticket['minutes'] }} min</p>
                    <ul class="lines">
                        @foreach ($ticket['lines'] as $line)
                            <li class="line" wire:key="line-{{ $line['key'] }}">
                                <span class="line-name">
                                    {{ $line['quantity'] }} {{ $line['name'] }}
                                    @if ($line['options'] !== '')
                                        <small>{{ $line['options'] }}</small>
                                    @endif
                                    @if (! is_null($line['note']))
                                        <small>{{ $line['note'] }}</small>
                                    @endif
                                    <small class="status">{{ $line['statusLabel'] }}</small>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($ticket['canStart'])
                        <button class="button button-main" type="button" wire:click="start({{ $ticket['orderId'] }})">Começar</button>
                    @elseif ($ticket['canFinish'])
                        <button class="button button-main" type="button" wire:click="ready({{ $ticket['orderId'] }})">Pronto</button>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
