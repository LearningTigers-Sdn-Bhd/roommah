<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_threads', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('place', 16);
            $table->char('owner_hash', 64);
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['property_id', 'escalated_at', 'resolved_at']);
            $table->index('reservation_unit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_threads');
    }
};
