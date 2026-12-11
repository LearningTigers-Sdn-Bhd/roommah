<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'user_id']);
            $table->index(['user_id', 'deactivated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_memberships');
    }
};
