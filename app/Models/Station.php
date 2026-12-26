<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Station extends Model
{
    protected $fillable = ['name', 'slug'];
}
