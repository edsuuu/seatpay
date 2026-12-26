<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PaymentEvent extends Model
{
    protected $fillable = ['provider', 'event_key', 'charge_id', 'processed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['processed_at' => 'immutable_datetime'];
    }
}
