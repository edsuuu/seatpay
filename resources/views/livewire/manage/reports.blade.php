<div class="reports">
    @if ($tapes === [])
        <section class="tab reports-empty">
            <h2 class="tab-title">Sem fitas</h2>
            <p>Nenhum dia foi fechado ainda. O caixa fecha o dia, e a fita aparece aqui.</p>
        </section>
    @else
        <header class="wall-head"><h2>Fechamentos</h2></header>
        <ul class="tapes">
            @foreach ($tapes as $tape)
                <li wire:key="tape-{{ $tape['id'] }}"><x-ui.tape :$tape /></li>
            @endforeach
        </ul>
        @if ($hasMore)
            <button class="button reports-more" type="button" wire:click="more" wire:loading.attr="disabled">Mostrar mais antigos</button>
        @endif
    @endif
</div>
