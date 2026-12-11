<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_code_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('transaction_code_id')->constrained('transaction_codes')->restrictOnDelete();
            $table->string('code', 54);
            $table->string('name', 100);
            $table->date('effective_from');
            $table->foreignId('changed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['transaction_code_id', 'effective_from']);
            $table->index('property_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_code_versions');
    }
};
