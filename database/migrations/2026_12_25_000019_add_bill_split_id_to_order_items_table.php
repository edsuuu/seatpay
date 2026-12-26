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
        $triggers = CheckConstraint::triggers('order_items');
        Schema::table('order_items', function (Blueprint $table): void {
            $table->foreignId('bill_split_id')->nullable()->constrained();
        });
        CheckConstraint::restore($triggers);

        CheckConstraint::add('order_items', 'bill_split_id', '{bill_split_id} IS NULL OR {payment_id} IS NULL');
    }
};
