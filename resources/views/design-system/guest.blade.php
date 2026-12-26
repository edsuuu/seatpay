@inject('qrCode', 'App\Services\Payments\QrCodeService')
<div class="open-tab">
    <section class="sheet has-hole has-teeth">
        <h1 class="tab-title">Design system</h1>
        <p>Só no ambiente local. Os componentes da ficha, em todos os estados. Conteúdo de exemplo.</p>

        <h2>Item</h2>
        <ul class="lines">
            @foreach ([
                ['received', 'recebido', '', '', false, true],
                ['preparing', 'preparando', '', '', true, false],
                ['ready', 'pronto', 'paying', 'Caio está pagando', false, false],
                ['delivered', 'entregue', 'paid', 'pago por Caio', false, false],
                ['delivered', 'entregue', 'split', 'na divisão', false, false],
                ['delivered', 'entregue', 'refunding', 'em estorno', false, false],
                ['canceled', 'cancelado', 'canceled', '', false, false],
            ] as $index => [$status, $statusLabel, $hold, $holdLabel, $isMine, $canClaim])
                <x-ui.item :row="[
                    'key' => $index, 'quantity' => 1, 'name' => 'Chope', 'detail' => '500 ml', 'mark' => $isMine ? 'A' : 'C',
                    'owner' => $isMine ? 'Ana' : 'Caio', 'ownerId' => 2, 'unitId' => $index, 'isMine' => $isMine, 'canClaim' => $canClaim,
                    'total' => 'R$ 18,00', 'status' => $status, 'statusLabel' => $statusLabel, 'hold' => $hold, 'holdLabel' => $holdLabel, 'focus' => null,
                ]" />
            @endforeach
        </ul>

        <h2>Carimbo</h2>
        <p><x-ui.stamp size="big">pago</x-ui.stamp></p>
        <p><x-ui.stamp>vencido</x-ui.stamp></p>
        <p><x-ui.stamp size="small">esgotado</x-ui.stamp></p>
    </section>

    <section class="sheet has-teeth is-right">
        <h2>Botões</h2>
        <button class="button button-main" type="button">Pagar R$ 35,00</button>
        <button class="button button-main" type="button" disabled>Um instante…</button>
        <button class="button" type="button">Cancelar</button>

        <h2>Campo e avisos</h2>
        <x-ui.field label="Seu apelido" name="nickname" value="Ana" />
        <x-ui.notice message="A conta mudou. Confira o valor novo e tente de novo." />
        <x-ui.simulated />

        <h2>QR</h2>
        <x-ui.qr :svg="$qrCode->svg('https://seatpay.test/m/exemplo')" label="QR code de exemplo" address="https://seatpay.test/m/exemplo" />
    </section>
</div>

<div class="open-tab is-pair">
    <footer class="foot">
        <section class="sheet"><h2>Pé preso pelo picote</h2></section>
        <ul class="stubs">
            <x-ui.stub name="Ana" hint="a pagar" amount="R$ 35,00"><button class="button button-main" type="button">Pagar R$ 35,00</button></x-ui.stub>
            <x-ui.stub name="Caio" hint="a pagar" amount="R$ 40,00" />
        </ul>
    </footer>
    <footer class="foot is-right">
        <section class="sheet"><h2>Pé rasgado</h2></section>
        <ul class="stubs is-torn">
            <x-ui.stub name="Ana" amount="R$ 35,00" state="paid" />
            <x-ui.stub name="Caio" amount="R$ 40,00" state="paying" />
            <x-ui.stub name="Rui" hint="a pagar" amount="R$ 12,00">
                <x-ui.stamp size="small">recusado</x-ui.stamp>
                <p class="stub-hint">O banco recusou o Pix. Nada foi cobrado; dá para tentar de novo.</p>
            </x-ui.stub>
            <x-ui.stub name="Caixa" amount="R$ 10,00" state="refunding" />
        </ul>
    </footer>
</div>
