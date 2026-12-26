<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property BillSplit $billSplit
 */
final class BillShare extends Model
{
    protected $fillable = ['bill_split_id', 'payment_id', 'amount_cents'];

    /**
     * @return BelongsTo<BillSplit, $this>
     */
    public function billSplit(): BelongsTo
    {
        return $this->belongsTo(BillSplit::class);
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
        return ['amount_cents' => 'integer'];
    }
}
