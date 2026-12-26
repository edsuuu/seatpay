<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Money;
use App\Models\DayClosing;
use App\Models\Payment;
use App\Services\Closing\DayClosingService;
use Carbon\CarbonInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uma linha por pagamento do fechamento, com ponto e vírgula e BOM, como a planilha em português espera.
 */
final class ClosingExportController
{
    private const array HEADER = [
        'fechamento', 'comanda', 'mesa', 'pagamento', 'meio', 'situacao', 'valor_centavos', 'valor_reais', 'pago_por',
        'recebido_por', 'criado_em', 'estornado_por', 'motivo_do_estorno', 'estornado_em',
    ];

    public function __invoke(DayClosing $dayClosing, DayClosingService $dayClosingService): StreamedResponse
    {
        $payments = $dayClosingService->payments($dayClosing);

        return response()->streamDownload(function () use ($payments, $dayClosing): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            fwrite($output, "\u{FEFF}");
            fputcsv($output, self::HEADER, ';', escape: '');
            foreach ($payments as $payment) {
                fputcsv($output, $this->row($dayClosing, $payment), ';', escape: '');
            }
            fclose($output);
        }, "seatpay-fechamento-{$dayClosing->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<int, int|string>
     */
    private function row(DayClosing $dayClosing, Payment $payment): array
    {
        return [
            $dayClosing->id,
            $payment->table_session_id,
            $this->text($payment->tableSession->diningTable->name),
            $payment->id,
            $payment->method->label(),
            $payment->status->label(),
            $payment->amount_cents,
            Money::toTyped($payment->amount_cents),
            $this->text($payment->guest?->nickname),
            $this->text($payment->user?->name),
            $this->moment($payment->created_at),
            $this->text($payment->refundedBy?->name),
            $this->text($payment->refund_reason),
            $this->moment($payment->refunded_at),
        ];
    }

    /**
     * Texto que a pessoa escreveu e a planilha leria como fórmula ganha um apóstrofo na frente.
     */
    private function text(?string $text): string
    {
        $text = (string) $text;

        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'{$text}" : $text;
    }

    private function moment(?CarbonInterface $moment): string
    {
        return (string) $moment?->timezone((string) config('seatpay.timezone'))->format('Y-m-d H:i:s');
    }
}
