<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PaymentMethodEnum;
use App\Domain\PaymentStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Payment extends Model
{
    protected $fillable = [
        'table_session_id', 'guest_id', 'user_id', 'method', 'amount_cents', 'status', 'client_token', 'request_hash',
        'reference', 'provider_charge_id', 'pix_code', 'expires_at',
    ];

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethodEnum::class,
            'amount_cents' => 'integer',
            'status' => PaymentStatusEnum::class,
            'expires_at' => 'immutable_datetime',
        ];
    }
}
