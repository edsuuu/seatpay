@props(['tape'])
{{-- A fita do fechamento: o mesmo papel, estreito como o de uma calculadora. --}}
<article {{ $attributes->class(['tab', 'tape']) }} data-testid="tape">
    <h3 class="tape-title">Fechamento {{ $tape['id'] }}</h3>
    <p>{{ $tape['closedAt'] }}<br>por {{ $tape['closedBy'] }}</p>
    <dl class="totals">
        @foreach ($tape['methods'] as $label => $amount)
            <div><dt>{{ $label }}</dt><dd class="money">{{ $amount }}</dd></div>
        @endforeach
        <div class="is-due"><dt>Total</dt><dd class="money" data-testid="tape-total">{{ $tape['total'] }}</dd></div>
    </dl>
    <dl class="totals tape-rest">
        <div><dt>Estornado</dt><dd class="money">{{ $tape['refunded'] }}</dd></div>
        @foreach ($tape['counts'] as $label => $count)
            <div><dt>{{ $label }}</dt><dd>{{ $count }}</dd></div>
        @endforeach
    </dl>
    <a class="button" href="{{ $tape['exportUrl'] }}" download>Baixar CSV<span class="visually-hidden"> do fechamento {{ $tape['id'] }}</span></a>
</article>
