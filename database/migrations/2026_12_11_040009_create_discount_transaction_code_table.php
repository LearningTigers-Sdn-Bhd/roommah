<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_transaction_code', function (Blueprint $table): void {
            $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
            $table->foreignId('transaction_code_id')->constrained('transaction_codes')->restrictOnDelete();

            $table->primary(['discount_id', 'transaction_code_id']);
            $table->index('transaction_code_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_transaction_code');
    }
};
