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
        Schema::create('options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('option_group_id')->constrained();
            $table->string('name', 60);
            $table->integer('price_delta_cents')->default(0);
            $table->timestamps();
        });

        CheckConstraint::add('options', 'price_delta_cents', '{price_delta_cents} >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('options');
    }
};
