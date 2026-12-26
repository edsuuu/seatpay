<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\SessionStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property DiningTable $diningTable
 */
final class TableSession extends Model
{
    protected $fillable = [
        'dining_table_id', 'open_table_id', 'status', 'pin', 'failed_pin_attempts', 'opened_by', 'closed_by', 'closed_at',
        'total_cents', 'paid_cents',
    ];

    /**
     * @return BelongsTo<DiningTable, $this>
     */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }

    /**
     * @return HasMany<Guest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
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
            'status' => SessionStatusEnum::class,
            'closed_at' => 'immutable_datetime',
            'total_cents' => 'integer',
            'paid_cents' => 'integer',
        ];
    }
}
