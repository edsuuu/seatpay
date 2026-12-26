<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $guest_id
 * @property MenuItem $menuItem
 * @property array<int, int> $option_ids
 */
final class CartLine extends Model
{
    protected $fillable = ['guest_id', 'menu_item_id', 'option_ids', 'note', 'quantity'];

    /**
     * @return BelongsTo<MenuItem, $this>
     */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['option_ids' => 'array', 'quantity' => 'integer'];
    }
}
