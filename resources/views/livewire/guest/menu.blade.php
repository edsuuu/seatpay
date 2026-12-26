<section class="menu">
    <x-notice :message="$notice" />

    @if ($cart !== [])
        <div class="cart" aria-label="A enviar" role="group">
            <h2>A enviar</h2>
            <ul class="lines">
                @foreach ($cart as $line)
                    <li class="line" wire:key="cart-{{ $line['id'] }}" data-testid="cart-line">
                        <span class="line-name">
                            {{ $line['quantity'] }} {{ $line['name'] }}
                            @if ($line['options'] !== '')
                                <small>{{ $line['options'] }}</small>
                            @endif
                            @if (! is_null($line['note']))
                                <small>{{ $line['note'] }}</small>
                            @endif
                            @if (! is_null($line['problem']))
                                <small class="problem">{{ $line['problem'] }}</small>
                            @endif
                        </span>
                        <span class="line-price">{{ $line['total'] }}</span>
                        <button class="button" type="button" wire:click="remove({{ $line['id'] }})" aria-label="Tirar {{ $line['name'] }}">Tirar</button>
                    </li>
                @endforeach
            </ul>
            <button class="button button-main" type="button" wire:click="send" wire:loading.attr="disabled" wire:target="send">Enviar pedido</button>
        </div>
    @endif

    <details open>
        <summary>Cardápio</summary>
        @forelse ($categories as $category)
            <h2 wire:key="category-{{ $category['id'] }}">{{ $category['name'] }}</h2>
            @foreach ($category['items'] as $item)
                <form class="dish" wire:submit="add({{ $item['id'] }})" wire:key="item-{{ $item['id'] }}" aria-label="{{ $item['name'] }}">
                    <div class="line">
                        <span class="line-name">
                            {{ $item['name'] }}
                            <small>{{ $item['description'] }}</small>
                        </span>
                        <span class="line-price">{{ $item['price'] }}</span>
                    </div>
                    @if (! $item['isAvailable'])
                        <p class="stamp stamp-small">esgotado</p>
                    @elseif ($canOrder)
                        @foreach ($item['groups'] as $group)
                            <fieldset wire:key="group-{{ $group['id'] }}">
                                <legend>{{ $group['name'] }} <small>{{ $group['rule'] }}</small></legend>
                                @foreach ($group['options'] as $option)
                                    <label class="choice" wire:key="option-{{ $option['id'] }}">
                                        @if ($group['isMultiple'])
                                            <input type="checkbox" value="{{ $option['id'] }}" wire:model="choices.{{ $item['id'] }}.{{ $group['id'] }}">
                                        @else
                                            <input type="radio" name="group-{{ $group['id'] }}" value="{{ $option['id'] }}" wire:model="choices.{{ $item['id'] }}.{{ $group['id'] }}">
                                        @endif
                                        <span>{{ $option['name'] }} {{ $option['extra'] }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach
                        <div class="dish-foot">
                            <label class="field field-small">
                                <span>Quantos</span>
                                <input type="number" inputmode="numeric" min="1" max="{{ config('seatpay.max_units_per_line') }}" wire:model="quantities.{{ $item['id'] }}">
                            </label>
                            <label class="field">
                                <span>Observação</span>
                                <input type="text" maxlength="140" wire:model="notes.{{ $item['id'] }}">
                            </label>
                            <button class="button" type="submit">Pôr na comanda</button>
                        </div>
                    @endif
                </form>
            @endforeach
        @empty
            <p>O cardápio está vazio.</p>
        @endforelse
    </details>
</section>
