<div class="salon" wire:poll.4s>
    <section class="sheet has-hole has-teeth to-deliver" aria-labelledby="to-deliver">
        <h2 id="to-deliver" tabindex="-1" data-focus="to-deliver">Para levar</h2>
        <x-ui.notice :message="$notice" />
        @if ($rows === [])
            <p>Nada pronto agora.</p>
        @else
            <ul class="lines">
                @foreach ($rows as $row)
                    <li class="line" wire:key="row-{{ $row['orderId'] }}-{{ $row['line'] }}" data-testid="to-deliver">
                        <span class="line-name">
                            <strong>{{ $row['table'] }}, {{ $row['nickname'] }}</strong><br>
                            {{ $row['quantity'] }}× {{ $row['name'] }}
                            @if ($row['detail'] !== '')
                                <span class="soft">{{ $row['detail'] }}</span>
                            @endif
                        </span>
                        <button class="button" type="button" wire:click="deliver({{ $row['orderId'] }}, {{ $row['line'] }})" wire:loading.attr="disabled" wire:target="deliver" aria-label="Entregue: {{ $row['name'] }}, {{ $row['table'] }}">Entregue</button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="spots" aria-labelledby="tables">
        <header class="wall-head">
            <h2 id="tables">Mesas</h2>
            <p>{{ $openCount === 1 ? '1 aberta' : "{$openCount} abertas" }} de {{ count($tables) }}</p>
        </header>
        @if ($tables === [])
            <p>Nenhuma mesa cadastrada. A gerência cria as mesas na página Casa.</p>
        @else
            <ul class="grid">
                @foreach ($tables as $table)
                    <li wire:key="table-{{ $table['id'] }}" data-testid="table">
                        <a @class(['spot', 'tab' => $table['isOpen']]) href="{{ $table['url'] }}">
                            <h3 class="spot-name">{{ $table['name'] }}</h3>
                            @if (! $table['isOpen'])
                                <span>livre</span>
                            @else
                                <span class="spot-people">{{ $table['people'] === '' ? 'aberta, ninguém entrou ainda' : $table['people'] }}</span>
                                @if ($table['readyCount'] > 0)
                                    <x-ui.stamp size="small">{{ $table['readyCount'] === 1 ? '1 pronto' : "{$table['readyCount']} prontos" }}</x-ui.stamp>
                                @endif
                                @if ($table['isPaying'])
                                    <strong class="late">pagando</strong>
                                @endif
                                @if ($table['hasDue'])
                                    <span>falta <span class="money">{{ $table['due'] }}</span></span>
                                @endif
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
