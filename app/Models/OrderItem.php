<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ItemStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property Order $order
 * @property array<int, string> $options
 */
final class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'table_session_id', 'menu_item_id', 'station_id', 'guest_id', 'line', 'name', 'options', 'note',
        'price_cents', 'status', 'canceled_by', 'cancel_reason', 'bill_split_id', 'payment_id',
    ];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'line' => 'integer',
            'price_cents' => 'integer',
            'status' => ItemStatusEnum::class,
        ];
    }
}
