<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class DiningTable extends Model
{
    protected $fillable = ['name', 'qr_token', 'is_active'];

    /**
     * @return HasOne<TableSession, $this>
     */
    public function openSession(): HasOne
    {
        return $this->hasOne(TableSession::class, 'open_table_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
