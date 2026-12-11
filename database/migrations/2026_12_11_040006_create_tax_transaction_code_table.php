<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_transaction_code', function (Blueprint $table): void {
            $table->foreignId('tax_id')->constrained('taxes')->cascadeOnDelete();
            $table->foreignId('transaction_code_id')->constrained('transaction_codes')->restrictOnDelete();

            $table->primary(['tax_id', 'transaction_code_id']);
            $table->index('transaction_code_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_transaction_code');
    }
};
