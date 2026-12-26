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
        Schema::create('bill_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bill_split_id')->constrained();
            $table->foreignId('payment_id')->nullable()->constrained();
            $table->integer('amount_cents');
            $table->timestamps();
        });

        CheckConstraint::add('bill_shares', 'amount_cents', '{amount_cents} > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_shares');
    }
};
