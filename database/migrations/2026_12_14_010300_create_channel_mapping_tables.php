<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links a room type and a rate plan pair to its room type and rate plan at Channex. `sell_mode` is what the
     * structure sync sent, so the ARI values keep the shape Channex holds until the structure is synced again.
     */
    public function up(): void
    {
        Schema::create('channel_room_type_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->string('external_room_type_id', 40);
            $table->timestamps();

            $table->unique(['channel_property_id', 'room_type_id']);
            $table->unique(['channel_property_id', 'external_room_type_id']);
        });

        Schema::create('channel_rate_plan_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->string('external_rate_plan_id', 40);
            $table->string('sell_mode', 12);
            $table->timestamps();

            $table->unique(['channel_property_id', 'rate_plan_id', 'room_type_id']);
            $table->unique(['channel_property_id', 'external_rate_plan_id']);
            $table->index(['room_type_id', 'rate_plan_id']);
        });

        DB::statement("ALTER TABLE channel_rate_plan_mappings ADD CONSTRAINT channel_rate_plan_mappings_sell_mode_check CHECK (sell_mode IN ('per_room', 'per_person'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_rate_plan_mappings');
        Schema::dropIfExists('channel_room_type_mappings');
    }
};
