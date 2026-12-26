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
        Schema::create('table_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dining_table_id')->constrained();
            $table->foreignId('open_table_id')->nullable()->unique()->constrained('dining_tables');
            $table->string('status', 20);
            $table->string('pin', 4);
            $table->unsignedSmallInteger('failed_pin_attempts')->default(0);
            $table->unsignedInteger('bill_version')->default(0);
            $table->foreignId('opened_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->integer('total_cents')->nullable();
            $table->integer('paid_cents')->nullable();
            $table->timestamps();
        });

        CheckConstraint::add(
            'table_sessions',
            'open_table_id',
            "({status} = 'open' AND {open_table_id} IS NOT NULL AND {open_table_id} = {dining_table_id}) OR ({status} = 'closed' AND {open_table_id} IS NULL)",
        );
        CheckConstraint::add('table_sessions', 'total_cents', '{total_cents} >= 0');
        CheckConstraint::add('table_sessions', 'paid_cents', '{paid_cents} >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('table_sessions');
    }
};
