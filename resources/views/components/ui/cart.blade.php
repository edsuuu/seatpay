@props(['cart', 'canSend', 'cartCount', 'cartTotal', 'maxQuantity'])
@if ($cart !== [])
    <div class="cart" role="group" aria-label="A enviar">
        <h2>A enviar</h2>
        <ul class="lines">
            @foreach ($cart as $line)
                <li class="line" wire:key="cart-{{ $line['id'] }}" data-testid="cart-line">
                    <span>{{ $line['quantity'] }}</span>
                    <span class="line-name">{{ $line['name'] }}</span>
                    <span></span>
                    <span class="line-price">{{ $line['total'] }}</span>
                    @if ($line['options'] !== '' || (string) $line['note'] !== '' || ! is_null($line['problem']))
                        <span class="line-more">
                            @if ($line['options'] !== '')
                                <span class="line-note">{{ $line['options'] }}</span>
                            @endif
                            @if ((string) $line['note'] !== '')
                                <span class="line-note">{{ $line['note'] }}</span>
                            @endif
                            @if (! is_null($line['problem']))
                                <strong class="line-note problem"><x-icon.triangle-alert /> {{ $line['problem'] }} Tire para enviar.</strong>
                            @endif
                        </span>
                    @endif
                    <span class="cart-tools">
                        <button class="button" type="button" wire:click="changeQuantity({{ $line['id'] }}, {{ $line['quantity'] - 1 }})" @disabled($line['quantity'] === 1) aria-label="Um a menos: {{ $line['name'] }}"><x-icon.minus /></button>
                        <button class="button" type="button" wire:click="changeQuantity({{ $line['id'] }}, {{ $line['quantity'] + 1 }})" @disabled($line['quantity'] === $maxQuantity) aria-label="Um a mais: {{ $line['name'] }}"><x-icon.plus /></button>
                        <button class="button" type="button" wire:click="remove({{ $line['id'] }})" aria-label="Tirar {{ $line['name'] }}">Tirar</button>
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
    <div class="send">
        @if ($canSend)
            <button class="button button-main" type="button" wire:key="send" wire:click="send" wire:loading.attr="disabled" wire:target="send">
                <span wire:loading.remove wire:target="send">Enviar pedido: {{ $cartCount }} por <span class="money">{{ $cartTotal }}</span></span>
                <span wire:loading wire:target="send">Enviando…</span>
            </button>
        @else
            <p><strong>Tire o que não dá mais para pedir e o envio volta.</strong></p>
        @endif
    </div>
@endif
