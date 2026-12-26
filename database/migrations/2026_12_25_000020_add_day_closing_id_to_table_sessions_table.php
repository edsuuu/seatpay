<?php

declare(strict_types=1);

use App\Database\CheckConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $triggers = CheckConstraint::triggers('table_sessions');
        Schema::table('table_sessions', function (Blueprint $table): void {
            $table->foreignId('day_closing_id')->nullable()->constrained();
        });
        CheckConstraint::restore($triggers);

        CheckConstraint::add('table_sessions', 'day_closing_id', "{day_closing_id} IS NULL OR {status} = 'closed'");
    }
};
