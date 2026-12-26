<section class="tab">
    <h1 class="tab-title">seatpay</h1>
    <p class="soft">Entrada da equipe.</p>
    <form class="form" wire:submit="enter">
        <label class="field">
            <span>E-mail</span>
            <input type="email" wire:model="email" autocomplete="username" required @error('email') aria-invalid="true" aria-describedby="login-error" @enderror>
        </label>
        <label class="field">
            <span>Senha</span>
            <input type="password" wire:model="password" autocomplete="current-password" required>
        </label>
        <div id="login-error" role="alert">
            @foreach ($errors->all() as $message)
                <p class="notice">{{ $message }}</p>
            @endforeach
        </div>
        <button class="button button-main" type="submit">Entrar</button>
    </form>
</section>
