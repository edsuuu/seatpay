<div class="board" wire:poll.3s>
    <header class="wall-head">
        <h2>{{ $stationName }}</h2>
        <p role="status">
            {{ count($tickets) === 1 ? '1 pedido' : count($tickets).' pedidos' }}@if ($lateCount > 0), {{ $lateCount === 1 ? '1 atrasado' : "{$lateCount} atrasados" }}@endif
        </p>
        <x-ui.station-links :$stations />
        <a class="button" href="{{ $soldOutUrl }}">Esgotados{{ $soldOutCount > 0 ? ": {$soldOutCount}" : '' }}</a>
    </header>
    <x-ui.notice :message="$notice" />

    @if ($tickets === [])
        <section class="tab rail-empty" wire:key="rail-empty" data-focus="rail" tabindex="-1">
            <h3 class="tab-title">Tudo em dia</h3>
            <p>Nenhum pedido esperando. O próximo aparece aqui sozinho.</p>
        </section>
    @else
        <div class="rail" role="region" tabindex="0" wire:key="rail" data-focus="rail" aria-label="Pedidos, do mais antigo para o mais novo">
            <ol>
                @foreach ($tickets as $ticket)
                    <li @class(['tab', 'ticket', 'is-down' => $ticket['isDown']]) wire:key="ticket-{{ $ticket['orderId'] }}" data-testid="ticket">
                        <h3 class="ticket-table">
                            <button class="ticket-grip" type="button" wire:click="lower({{ $ticket['orderId'] }})" aria-expanded="{{ $ticket['isDown'] ? 'true' : 'false' }}">{{ $ticket['table'] }}</button>
                        </h3>
                        <p class="ticket-who">{{ $ticket['nickname'] }}@if (! $ticket['isLate']), há {{ $ticket['minutes'] }} min @endif</p>
                        <p class="ticket-stamps">
                            <x-ui.stamp size="small" wire:key="stamp-{{ $ticket['statusLabel'] }}" data-testid="ticket-status">{{ $ticket['statusLabel'] }}</x-ui.stamp>
                            @if ($ticket['isLate'])
                                <strong class="late">+{{ $ticket['minutes'] }} min, atrasada</strong>
                            @endif
                        </p>
                        <ul class="lines">
                            @foreach ($ticket['lines'] as $line)
                                <li class="line" wire:key="line-{{ $line['key'] }}">
                                    <span class="line-name">{{ $line['quantity'] }}× {{ $line['name'] }}</span>
                                    @if ($line['options'] !== '')
                                        <span class="ticket-more">{{ $line['options'] }}</span>
                                    @endif
                                    @if ($line['note'] !== '')
                                        <strong class="ticket-more">{{ $line['note'] }}</strong>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($ticket['isDown'])
                            {{-- Os dois botões ficam sempre no lugar: um toque duplo em "Começar" não acerta o "Pronto". --}}
                            <div class="ticket-tools">
                                <button class="button button-main" type="button" wire:click="start({{ $ticket['orderId'] }})" @disabled(! $ticket['canStart'])>Começar</button>
                                <button class="button button-main" type="button" wire:click="ready({{ $ticket['orderId'] }})" data-focus="finish-{{ $ticket['orderId'] }}" @disabled($ticket['canStart'] || ! $ticket['canFinish'])>Pronto</button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @endif
</div>
