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
        Schema::create('cart_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guest_id')->constrained();
            $table->foreignId('menu_item_id')->constrained();
            $table->json('option_ids');
            $table->string('note', 140)->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
        });

        CheckConstraint::add('cart_lines', 'quantity', '{quantity} > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_lines');
    }
};
