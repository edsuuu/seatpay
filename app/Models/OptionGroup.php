<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class OptionGroup extends Model
{
    protected $fillable = ['menu_item_id', 'name', 'min_select', 'max_select'];

    /**
     * @return HasMany<Option, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(Option::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['min_select' => 'integer', 'max_select' => 'integer'];
    }
}
