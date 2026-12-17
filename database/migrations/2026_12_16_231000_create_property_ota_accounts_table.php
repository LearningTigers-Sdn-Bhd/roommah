<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_ota_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ota_channel_id')->constrained()->restrictOnDelete();
            $table->string('custom_name', 100)->nullable();
            $table->string('listing_id', 100)->nullable();
            $table->text('username')->nullable();
            $table->text('password')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestampsTz();
            $table->index(['property_id', 'processed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_ota_accounts');
    }
};
