<footer @class(['foot', 'is-right' => ! $isOpen]) id="foot">
    {{-- O Livewire lê o wire:poll uma vez só, ao criar o elemento: ritmo novo pede elemento novo. --}}
    @if (! is_null($pix))
        <span hidden wire:key="poll-paying" wire:poll.2s="checkPayment"></span>
    @elseif ($isOpen)
        <span hidden wire:key="poll-open" wire:poll.4s></span>
    @endif
    <section class="sheet" aria-labelledby="bill">
        <h2 id="bill" tabindex="-1" data-focus="foot">A conta</h2>
        <x-ui.notice :message="$notice" />

        @if ($hasBill)
            <dl class="totals">
                <div><dt>Total</dt><dd class="money" data-testid="total">{{ $total }}</dd></div>
                <div><dt>Pago</dt><dd class="money" data-testid="paid">{{ $paid }}</dd></div>
                <div><dt>Em andamento</dt><dd class="money" data-testid="in-progress">{{ $inProgress }}</dd></div>
                <div class="is-due"><dt>Falta</dt><dd class="money" data-testid="due">{{ $due }}</dd></div>
            </dl>
        @else
            <p>A conta começa no primeiro pedido.</p>
        @endif

        @foreach ($splits as $splitId => $split)
            <div class="form" wire:key="split-{{ $splitId }}">
                <p>Conta dividida em {{ $split['parts'] }} partes iguais. O que for pedido agora fica fora da divisão.</p>
                @if ($split['canUndo'])
                    <button class="button" type="button" wire:click="undoSplit({{ $splitId }})" wire:loading.attr="disabled" wire:target="undoSplit">Desfazer a divisão</button>
                @endif
            </div>
        @endforeach

        @if ($canSplit)
            <details class="divide" wire:ignore.self>
                <summary><x-icon.scissors /> Dividir por igual</summary>
                <form class="divide-form" wire:submit="split" novalidate>
                    <x-ui.field label="Em quantas partes, de 2 a 20" name="parts" type="number" inputmode="numeric" min="2" max="20" wire:model="parts" />
                    <button class="button" type="submit" wire:loading.attr="disabled" wire:target="split">Rasgar a conta</button>
                </form>
            </details>
        @endif

        @if (! $isOpen)
            <x-ui.simulated />
        @endif
    </section>

    @if ($hasBill)
        <ul @class(['stubs', 'is-torn' => $isTorn]) aria-label="Canhotos">
            @if (! is_null($pix))
                <li class="stub is-open-wide" wire:key="mine-paying" data-testid="paying" data-state="paying">
                    <div class="stub-paying">
                        <h3 class="stub-name">{{ $myName }}, pagando</h3>
                        <p class="stub-amount">{{ $pix['amount'] }}</p>
                        <x-ui.simulated />
                        @if (is_null($pix['code']))
                            <p role="status">Gerando o Pix…</p>
                        @else
                            <x-ui.qr :svg="$pix['qr']" label="QR code do Pix simulado" />
                            <div class="field">
                                <label for="pix-code">Pix copia e cola</label>
                                <input id="pix-code" type="text" value="{{ $pix['code'] }}" readonly>
                            </div>
                            <button class="button" type="button" data-copy="pix-code"><x-icon.copy /> <span data-label role="status">Copiar código</span></button>
                            <a class="button button-main" href="{{ $pix['code'] }}" target="_blank" rel="noopener">Abrir o Pix simulado <x-icon.external-link /></a>
                        @endif
                        <p>Vence em <strong data-testid="time-left">{{ $pix['timeLeft'] }}</strong></p>
                        <button class="button" type="button" wire:click="cancelPayment" wire:loading.attr="disabled" wire:target="cancelPayment">Cancelar este Pix</button>
                    </div>
                </li>
            @endif

            @if ($hasMine)
                <x-ui.stub :name="$myName" :hint="$hasMyItems ? 'a pagar' : 'nada seu em aberto'" :amount="$myAmount" wire:key="mine" data-owner="me">
                    @if (! is_null($outcome))
                        <x-ui.stamp size="small" wire:key="outcome-{{ $outcome['label'] }}" data-testid="outcome">{{ $outcome['label'] }}</x-ui.stamp>
                        <p class="stub-hint">{{ $outcome['reason'] }}</p>
                    @endif
                    @if ($hasRest)
                        <label class="choice">
                            <input type="checkbox" wire:model.live="withRest">
                            <span>Levar o resto da mesa</span>
                        </label>
                    @endif
                    @if ($hasMyItems)
                        <x-ui.pay-button action="payMine({{ $payCents }})">Pagar <span class="money">{{ $payAmount }}</span></x-ui.pay-button>
                    @elseif ($dueCents > 0)
                        <x-ui.pay-button action="payRest({{ $dueCents }})">Pagar o resto da mesa <span class="money">{{ $due }}</span></x-ui.pay-button>
                    @endif
                </x-ui.stub>
            @endif

            @foreach ($openStubs as $stub)
                <x-ui.stub :name="$stub['name']" :hint="$stub['hint']" :amount="$stub['amount']" wire:key="{{ $stub['key'] }}" />
            @endforeach

            @if ($ownerlessCents > 0)
                <x-ui.stub name="Mesa" hint="itens sem dono" :amount="$ownerlessAmount" wire:key="ownerless">
                    @if ($canPay)
                        <x-ui.pay-button action="payOwnerless({{ $ownerlessCents }})">Pagar <span class="money">{{ $ownerlessAmount }}</span></x-ui.pay-button>
                    @endif
                </x-ui.stub>
            @endif

            @foreach ($shareStubs as $stub)
                <x-ui.stub :name="$stub['name']" :hint="$stub['hint']" :amount="$stub['amount']" :state="$stub['state']" wire:key="{{ $stub['key'] }}">
                    @if ($canPay && $stub['state'] === 'open')
                        <x-ui.pay-button action="payShare({{ $stub['shareId'] }}, {{ $stub['cents'] }})">Pagar esta parte</x-ui.pay-button>
                    @endif
                </x-ui.stub>
            @endforeach

            @foreach ($paymentStubs as $stub)
                <x-ui.stub :name="$stub['name']" :hint="$stub['hint']" :amount="$stub['amount']" :state="$stub['state']" wire:key="{{ $stub['key'] }}" />
            @endforeach
        </ul>
    @endif
</footer>
