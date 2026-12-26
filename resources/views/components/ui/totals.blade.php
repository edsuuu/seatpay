@props(['total', 'paid', 'inProgress', 'due'])
<dl class="totals">
    <div><dt>Total</dt><dd class="money" data-testid="total">{{ $total }}</dd></div>
    <div><dt>Pago</dt><dd class="money" data-testid="paid">{{ $paid }}</dd></div>
    <div><dt>Em andamento</dt><dd class="money" data-testid="in-progress">{{ $inProgress }}</dd></div>
    <div class="is-due"><dt>Falta</dt><dd class="money" data-testid="due">{{ $due }}</dd></div>
</dl>
