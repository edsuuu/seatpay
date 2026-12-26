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
        $triggers = CheckConstraint::triggers('payments');
        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('canceled_by')->nullable()->constrained('users');
            $table->foreignId('refunded_by')->nullable()->constrained('users');
            $table->string('refund_reason', 140)->nullable();
            $table->timestamp('late_approved_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
        });
        CheckConstraint::restore($triggers);

        CheckConstraint::add('payments', 'refunded_at', "{refunded_at} IS NULL OR {status} = 'refunded'");
    }
};
