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
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('table_session_id')->constrained();
            $table->foreignId('menu_item_id')->constrained();
            $table->foreignId('station_id')->constrained();
            $table->foreignId('guest_id')->nullable()->constrained();
            $table->unsignedSmallInteger('line');
            $table->string('name', 80);
            $table->json('options');
            $table->string('note', 140)->nullable();
            $table->integer('price_cents');
            $table->string('status', 20);
            $table->foreignId('canceled_by')->nullable()->constrained('users');
            $table->string('cancel_reason', 140)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained();
            $table->timestamps();

            $table->index(['station_id', 'status']);
        });

        CheckConstraint::add('order_items', 'price_cents', '{price_cents} > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
