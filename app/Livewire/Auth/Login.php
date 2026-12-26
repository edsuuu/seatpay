<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class Login extends Component
{
    public string $email = '';

    public string $password = '';

    /**
     * @throws ValidationException
     */
    public function enter(): void
    {
        $credentials = $this->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        $throttleKey = 'login|'.mb_strtolower($credentials['email']).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, (int) config('seatpay.login_attempts_per_minute'))) {
            throw ValidationException::withMessages(['email' => 'Muitas tentativas. Espere um minuto e tente de novo.']);
        }

        if (! Auth::attempt([...$credentials, 'is_active' => true])) {
            RateLimiter::hit($throttleKey);
            $this->reset('password');

            throw ValidationException::withMessages(['email' => 'E-mail ou senha não conferem.']);
        }

        RateLimiter::clear($throttleKey);
        session()->regenerate();

        $user = Auth::user();
        if ($user instanceof User) {
            $this->redirect($user->homeUrl());
        }
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }
}
