<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Gateways\Payments\InvalidWebhookException;
use App\Gateways\Payments\PaymentGatewayInterface;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class WebhookController
{
    public function __construct(
        private PaymentGatewayInterface $gateway,
        private PaymentService $paymentService,
    ) {}

    /**
     * @throws Throwable
     */
    public function __invoke(Request $request): Response
    {
        try {
            $notice = $this->gateway->parseWebhook($request->getContent(), (string) $request->header('X-Signature'));
        } catch (InvalidWebhookException $exception) {
            Log::channel('seatpay')->warning('[WARN] payment webhook refused', ['reason' => $exception->getMessage()]);

            return response('', 401);
        }

        $this->paymentService->handleWebhook($notice);

        return response()->noContent();
    }
}
