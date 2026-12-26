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
        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_category_id')->constrained();
            $table->foreignId('station_id')->nullable()->constrained();
            $table->string('name', 80);
            $table->string('description', 200)->nullable();
            $table->integer('price_cents');
            $table->boolean('is_available')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        CheckConstraint::add('menu_items', 'price_cents', '{price_cents} > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
