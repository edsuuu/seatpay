<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('table_session_id')->constrained();
            $table->string('nickname', 20);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['table_session_id', 'nickname']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guests');
    }
};
