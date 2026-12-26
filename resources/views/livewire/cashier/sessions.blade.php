<section class="sheet has-hole has-teeth ledger" aria-labelledby="sessions" wire:poll.4s>
    <header class="ledger-head">
        <h2 class="tab-title" id="sessions">Comandas abertas</h2>
        <a class="button" href="{{ route('cashier.closing') }}">Fechar o dia</a>
    </header>
    @if ($rows === [])
        <p>Nenhuma comanda aberta. Quando o salão abrir uma mesa, ela aparece aqui sozinha.</p>
    @else
        <p>{{ count($rows) === 1 ? '1 comanda' : count($rows).' comandas' }}, falta receber <strong class="money">{{ $due }}</strong></p>
        {{-- Os papéis vão escritos porque, no celular, cada linha vira bloco e o navegador deixaria de ler a tabela. --}}
        <table role="table" aria-labelledby="sessions">
            <thead role="rowgroup">
                <tr role="row">
                    <th role="columnheader" scope="col">Mesa</th>
                    <th role="columnheader" scope="col">Pessoas</th>
                    <th role="columnheader" scope="col">Total</th>
                    <th role="columnheader" scope="col">Pago</th>
                    <th role="columnheader" scope="col">Em andamento</th>
                    <th role="columnheader" scope="col">Falta</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @foreach ($rows as $row)
                    <tr role="row" wire:key="session-{{ $row['id'] }}" data-testid="session" @class(['is-current' => $row['isCurrent']])>
                        <th role="rowheader" scope="row"><a href="{{ $row['url'] }}" @if ($row['isCurrent']) aria-current="true" @endif>{{ $row['table'] }}</a></th>
                        <td role="cell" class="ledger-people">{{ $row['people'] === '' ? 'ninguém entrou' : $row['people'] }}</td>
                        <td role="cell" data-label="Total">{{ $row['total'] }}</td>
                        <td role="cell" data-label="Pago">{{ $row['paid'] }}</td>
                        <td role="cell" data-label="Em andamento" @class(['late' => $row['isPaying']])>{{ $row['inProgress'] }}</td>
                        <td role="cell" data-label="Falta" class="ledger-due">{{ $row['due'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
