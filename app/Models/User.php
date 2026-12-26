<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\StaffRoleEnum;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'role', 'station_id', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    public function homeUrl(): string
    {
        return route(match ($this->role) {
            StaffRoleEnum::Manager => 'manage.menu',
            StaffRoleEnum::Waiter => 'floor.tables',
            StaffRoleEnum::Cashier => 'cashier.sessions',
            StaffRoleEnum::Station => 'station.board',
        });
    }

    public function isManager(): bool
    {
        return $this->role === StaffRoleEnum::Manager;
    }

    /**
     * @return BelongsTo<Station, $this>
     */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => StaffRoleEnum::class,
            'is_active' => 'boolean',
        ];
    }
}
