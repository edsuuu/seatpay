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
        Schema::create('bill_splits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('table_session_id')->constrained();
            $table->unsignedSmallInteger('parts');
            $table->integer('amount_cents');
            $table->timestamps();
        });

        CheckConstraint::add('bill_splits', 'parts', '{parts} BETWEEN 2 AND 20');
        CheckConstraint::add('bill_splits', 'amount_cents', '{amount_cents} > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_splits');
    }
};
