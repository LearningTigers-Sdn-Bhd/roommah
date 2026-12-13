<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timeline_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained('properties')->cascadeOnDelete();
            $table->string('occupancy_position', 16)->default('bottom');
            $table->string('occupancy_rows', 16)->default('split');
            $table->foreignId('default_rate_plan_id')->nullable()->constrained('rate_plans')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE timeline_settings ADD CONSTRAINT timeline_settings_occupancy_position_check CHECK (occupancy_position IN ('top', 'bottom'))");
        DB::statement("ALTER TABLE timeline_settings ADD CONSTRAINT timeline_settings_occupancy_rows_check CHECK (occupancy_rows IN ('total', 'split', 'both'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('timeline_settings');
    }
};
