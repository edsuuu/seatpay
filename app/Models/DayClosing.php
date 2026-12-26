<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property User $user
 */
final class DayClosing extends Model
{
    protected $fillable = [
        'user_id', 'sessions_count', 'sold_items_count', 'canceled_items_count', 'total_cents', 'pix_cents', 'cash_cents',
        'card_cents', 'refunded_cents',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TableSession, $this>
     */
    public function tableSessions(): HasMany
    {
        return $this->hasMany(TableSession::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sessions_count' => 'integer',
            'sold_items_count' => 'integer',
            'canceled_items_count' => 'integer',
            'total_cents' => 'integer',
            'pix_cents' => 'integer',
            'cash_cents' => 'integer',
            'card_cents' => 'integer',
            'refunded_cents' => 'integer',
        ];
    }
}
