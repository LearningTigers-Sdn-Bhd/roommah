<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->index('reference', 'reservations_platform_reference_idx');
            $table->index('short_code', 'reservations_platform_short_code_idx');
            $table->index(['property_id', 'created_at'], 'reservations_property_created_idx');
        });

        Schema::table('properties', function (Blueprint $table): void {
            $table->index('went_live_at', 'properties_went_live_idx');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropIndex('reservations_platform_reference_idx');
            $table->dropIndex('reservations_platform_short_code_idx');
            $table->dropIndex('reservations_property_created_idx');
        });

        Schema::table('properties', function (Blueprint $table): void {
            $table->dropIndex('properties_went_live_idx');
        });
    }
};
