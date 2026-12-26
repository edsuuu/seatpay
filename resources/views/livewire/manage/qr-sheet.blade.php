<div class="qr-sheet">
    <header class="wall-head">
        <h2>Uma etiqueta por mesa</h2>
        <a class="back" href="{{ route('manage.house') }}">Voltar para a casa</a>
        @if ($labels !== [])
            <button class="button" type="button" data-print>Imprimir em A4</button>
        @endif
    </header>
    @if ($labels === [])
        <section class="tab"><p>Nenhuma mesa ativa. Crie as mesas na página Casa.</p></section>
    @else
        <ul class="labels">
            @foreach ($labels as $label)
                <li class="label" data-testid="label">
                    <h3>{{ $label['name'] }}</h3>
                    <p>Aponte a câmera para pedir e pagar.</p>
                    <x-ui.qr :svg="$label['qr']" label="QR code de {{ $label['name'] }}" :address="$label['address']" />
                </li>
            @endforeach
        </ul>
    @endif
</div>
