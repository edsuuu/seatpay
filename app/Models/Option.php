<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Option extends Model
{
    protected $fillable = ['option_group_id', 'name', 'price_delta_cents'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['price_delta_cents' => 'integer'];
    }
}
