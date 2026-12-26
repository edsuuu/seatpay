<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\StaffRoleEnum;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureStaffRole
{
    /**
     * O gerente entra em qualquer posto; quem foi desativado, em nenhum.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->is_active) {
            abort(403);
        }
        if ($user->role !== StaffRoleEnum::Manager && ! in_array($user->role->value, $roles, true)) {
            abort(403);
        }

        return $next($request);
    }
}
