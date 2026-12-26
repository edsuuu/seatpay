<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Tables\TableSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureGuestAtTable
{
    public function __construct(private TableSessionService $tableSessionService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $qrToken = (string) $request->route('qrToken');
        $table = $this->tableSessionService->tableAt($qrToken);
        if (is_null($this->tableSessionService->guestAt($table, $request->cookie((string) config('seatpay.guest_cookie'))))) {
            return redirect()->route('table.show', $qrToken);
        }

        return $next($request);
    }
}
