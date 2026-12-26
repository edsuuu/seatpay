<section @class(['sheet', 'order', 'is-right', 'has-teeth']) aria-label="Pedir" wire:poll.4s.visible>
    <details class="menu" wire:ignore.self @if ($startsOpen) open @endif>
        <summary data-focus="menu"><h2>{{ $canOrder ? 'Pedir' : 'Cardápio' }}</h2></summary>
        <div class="courses">
            @forelse ($categories as $category)
                <section class="course" wire:key="category-{{ $category['id'] }}" aria-labelledby="category-{{ $category['id'] }}">
                    <h3 id="category-{{ $category['id'] }}">{{ $category['name'] }}</h3>
                    @foreach ($category['items'] as $item)
                        @if ($canOrder && $item['isAvailable'])
                            <details class="dish" id="dish-{{ $item['id'] }}" wire:ignore.self wire:key="dish-{{ $item['id'] }}">
                                <summary class="line" data-focus="dish-{{ $item['id'] }}">
                                    <span class="line-name">{{ $item['name'] }}</span>
                                    <span class="line-price">{{ $item['price'] }}</span>
                                    <span class="line-more">{{ $item['description'] }}</span>
                                </summary>
                                <form class="dish-form" wire:submit="add({{ $item['id'] }})" aria-label="{{ $item['name'] }}" novalidate>
                                    @foreach ($item['groups'] as $group)
                                        <fieldset wire:key="group-{{ $group['id'] }}">
                                            <legend>{{ $group['name'] }} <small>{{ $group['rule'] }}</small></legend>
                                            @foreach ($group['options'] as $option)
                                                <label class="choice" wire:key="option-{{ $option['id'] }}">
                                                    @if ($group['isMultiple'])
                                                        <input type="checkbox" value="{{ $option['id'] }}" wire:model.live="choices.{{ $item['id'] }}.{{ $group['id'] }}">
                                                    @else
                                                        <input type="radio" name="group-{{ $group['id'] }}" value="{{ $option['id'] }}" wire:model.live="choices.{{ $item['id'] }}.{{ $group['id'] }}">
                                                    @endif
                                                    <span>{{ $option['name'] }}</span>
                                                    @if ($option['extra'] !== '')
                                                        <span class="money">{{ $option['extra'] }}</span>
                                                    @endif
                                                </label>
                                            @endforeach
                                        </fieldset>
                                    @endforeach
                                    <div class="dish-foot">
                                        <x-ui.field label="Quantos" name="quantities.{{ $item['id'] }}" type="number" inputmode="numeric" min="1" max="{{ $maxQuantity }}" wire:model.live.debounce.300ms="quantities.{{ $item['id'] }}" />
                                        <x-ui.field label="Observação" name="notes.{{ $item['id'] }}" maxlength="140" autocomplete="off" wire:model="notes.{{ $item['id'] }}" />
                                        <button class="button" type="submit" wire:loading.attr="disabled" wire:target="add({{ $item['id'] }})">
                                            <span>Pôr na comanda <span class="money" data-testid="chosen-price">{{ $item['chosenPrice'] }}</span></span>
                                        </button>
                                    </div>
                                    @if ($noticeAt === "dish-{$item['id']}")
                                        <x-ui.notice :message="$notice" />
                                    @endif
                                </form>
                            </details>
                        @else
                            <div @class(['dish', 'is-sold-out' => ! $item['isAvailable']]) wire:key="dish-closed-{{ $item['id'] }}" data-testid="menu-item">
                                <div class="line">
                                    <span class="line-name">{{ $item['name'] }}</span>
                                    <span class="line-price">{{ $item['price'] }}</span>
                                    <span class="line-more">
                                        <span class="line-note">{{ $item['description'] }}</span>
                                        @if (! $item['isAvailable'])
                                            <x-ui.stamp size="small">esgotado</x-ui.stamp>
                                        @endif
                                        @foreach ($item['groups'] as $group)
                                            <span class="line-note">{{ $group['name'] }}: @foreach ($group['options'] as $option){{ $option['name'] }}{{ $option['extra'] === '' ? '' : " ({$option['extra']})" }}{{ $loop->last ? '' : ', ' }}@endforeach</span>
                                        @endforeach
                                    </span>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </section>
            @empty
                <p>O cardápio ainda está vazio. Pergunte ao garçom o que tem hoje.</p>
            @endforelse
        </div>
    </details>

    @if ($noticeAt === 'cart')
        <x-ui.notice :message="$notice" />
    @endif

    @if ($wasSent)
        <p class="notice" role="status" tabindex="-1" data-focus="sent"><x-icon.check /> <span>Pedido enviado. Cada item mostra na comanda como está.</span></p>
    @endif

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
                        @if ($line['options'] !== '' || ! is_null($line['note']) || ! is_null($line['problem']))
                            <span class="line-more">
                                @if ($line['options'] !== '')
                                    <span class="line-note">{{ $line['options'] }}</span>
                                @endif
                                @if (! is_null($line['note']))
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
</section>
