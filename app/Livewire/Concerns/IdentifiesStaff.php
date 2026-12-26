<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

trait IdentifiesStaff
{
    /**
     * O papel já foi conferido pelo EnsureStaffRole, que o Livewire repete em cada ação.
     */
    protected function staff(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
