<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\BusinessRuleException;
use Closure;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

trait GuardsActions
{
    #[Locked]
    public string $notice = '';

    /**
     * Regra recusada aparece com o motivo; o limite de tentativas responde 429; falha de verdade vai para o registro e a tela pede outra tentativa.
     *
     * @param  Closure(): mixed  $action
     */
    protected function attempt(Closure $action): bool
    {
        $this->notice = '';

        try {
            $action();

            return true;
        } catch (BusinessRuleException $exception) {
            Log::channel('seatpay')->info('[INFO] action refused', ['component' => static::class, 'reason' => $exception->getMessage()]);
            $this->notice = $exception->getMessage();
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::channel('seatpay')->error('[ERROR] action failed', ['component' => static::class, 'exception' => $exception]);
            $this->notice = 'Não deu certo. Tente de novo.';
        }

        return false;
    }
}
