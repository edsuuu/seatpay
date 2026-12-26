<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * parts e amount_cents contam como a divisão nasceu; o que vale agora são as partes e as unidades dela.
 */
final class BillSplit extends Model
{
    protected $fillable = ['table_session_id', 'parts', 'amount_cents'];

    /**
     * @return HasMany<BillShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(BillShare::class);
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
        return ['parts' => 'integer', 'amount_cents' => 'integer'];
    }
}
