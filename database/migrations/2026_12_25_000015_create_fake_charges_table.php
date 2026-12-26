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
        Schema::create('fake_charges', function (Blueprint $table): void {
            $table->string('id', 32)->primary();
            $table->string('reference', 64)->unique();
            $table->integer('amount_cents');
            $table->string('status', 20);
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        CheckConstraint::add('fake_charges', 'amount_cents', '{amount_cents} > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('fake_charges');
    }
};
