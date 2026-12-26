<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PaymentStatusEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabela só do provedor simulado: fora do FakeGateway, ninguém a lê.
 */
final class FakeCharge extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'reference', 'amount_cents', 'status', 'expires_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'status' => PaymentStatusEnum::class,
            'expires_at' => 'immutable_datetime',
        ];
    }
}
