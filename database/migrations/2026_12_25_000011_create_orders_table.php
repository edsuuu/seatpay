<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('table_session_id')->constrained();
            $table->foreignId('guest_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('client_token', 64)->unique();
            $table->string('request_hash', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
