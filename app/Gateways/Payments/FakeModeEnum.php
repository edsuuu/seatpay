<?php

declare(strict_types=1);

namespace App\Gateways\Payments;

/**
 * Os defeitos que o provedor simulado sabe imitar, para teste (seatpay.payment.fake_mode).
 */
enum FakeModeEnum: string
{
    case DropResponse = 'drop_response';
    case ApproveAfterCancel = 'approve_after_cancel';
    case RefundDown = 'refund_down';
    case Down = 'down';
}
