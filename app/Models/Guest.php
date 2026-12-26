<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property TableSession $tableSession
 */
final class Guest extends Model
{
    protected $fillable = ['table_session_id', 'nickname', 'token_hash', 'revoked_at'];

    protected $hidden = ['token_hash'];

    /**
     * @return BelongsTo<TableSession, $this>
     */
    public function tableSession(): BelongsTo
    {
        return $this->belongsTo(TableSession::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['revoked_at' => 'immutable_datetime'];
    }
}
