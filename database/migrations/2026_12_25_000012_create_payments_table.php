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
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('table_session_id')->constrained();
            $table->foreignId('guest_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('method', 20);
            $table->integer('amount_cents');
            $table->string('status', 20);
            $table->string('client_token', 64)->unique();
            $table->string('request_hash', 64);
            $table->string('reference', 64)->unique();
            $table->string('provider_charge_id', 64)->nullable()->unique();
            $table->text('pix_code')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        CheckConstraint::add('payments', 'amount_cents', '{amount_cents} > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
