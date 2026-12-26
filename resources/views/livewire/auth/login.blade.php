<div class="open-tab is-pair is-centered">
    <section class="sheet has-hole has-teeth">
        <h1 class="tab-title">seatpay</h1>
        <p>Entrada da equipe: cozinha, salão, caixa e gerência.</p>
        <p class="soft">Vai comer aqui? Não precisa entrar: leia o QR code da sua mesa.</p>
    </section>
    <section class="sheet has-teeth is-right">
        <form class="form" wire:submit="enter" novalidate>
            <x-ui.field label="E-mail" name="email" type="email" wire:model="email" autocomplete="username" required />
            <x-ui.field label="Senha" name="password" type="password" wire:model="password" autocomplete="current-password" required />
            <button class="button button-main" type="submit" wire:loading.attr="disabled" wire:target="enter">
                <span wire:loading.remove wire:target="enter">Entrar</span>
                <span wire:loading wire:target="enter">Entrando…</span>
            </button>
        </form>
    </section>
</div>
