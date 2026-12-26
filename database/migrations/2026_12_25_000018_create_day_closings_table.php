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
        Schema::create('day_closings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('sessions_count')->default(0);
            $table->unsignedInteger('sold_items_count')->default(0);
            $table->unsignedInteger('canceled_items_count')->default(0);
            $table->integer('total_cents')->default(0);
            $table->integer('pix_cents')->default(0);
            $table->integer('cash_cents')->default(0);
            $table->integer('card_cents')->default(0);
            $table->integer('refunded_cents')->default(0);
            $table->timestamps();
        });

        CheckConstraint::add('day_closings', 'total_cents', '{total_cents} = {pix_cents} + {cash_cents} + {card_cents}');
        CheckConstraint::add('day_closings', 'refunded_cents', '{refunded_cents} >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('day_closings');
    }
};
