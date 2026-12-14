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
        Schema::create('rate_plan_inclusions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('rate_plan_id');
            $table->foreignId('charge_item_id')->constrained('charge_items')->restrictOnDelete();
            $table->unsignedBigInteger('meal_period_id')->nullable();
            $table->string('charging_unit', 30);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('allocated_amount', 12, 2);
            $table->string('starts_on', 30);
            $table->string('ends_on', 30);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['rate_plan_id', 'position']);
            $table->index(['property_id', 'meal_period_id']);
        });

        // Composite keys: a plan and a meal period must belong to the inclusion's own property.
        DB::statement('ALTER TABLE rate_plan_inclusions ADD CONSTRAINT rate_plan_inclusions_rate_plan_foreign FOREIGN KEY (rate_plan_id, property_id) REFERENCES rate_plans (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE rate_plan_inclusions ADD CONSTRAINT rate_plan_inclusions_meal_period_foreign FOREIGN KEY (meal_period_id, property_id) REFERENCES meal_periods (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE rate_plan_inclusions ADD CONSTRAINT rate_plan_inclusions_charging_unit_check CHECK (charging_unit IN ('per_item', 'per_night', 'per_stay', 'per_guest_night', 'per_guest'))");
        DB::statement("ALTER TABLE rate_plan_inclusions ADD CONSTRAINT rate_plan_inclusions_starts_on_check CHECK (starts_on IN ('arrival_day', 'day_after_arrival'))");
        DB::statement("ALTER TABLE rate_plan_inclusions ADD CONSTRAINT rate_plan_inclusions_ends_on_check CHECK (ends_on IN ('departure_day', 'night_before_departure'))");
        DB::statement('ALTER TABLE rate_plan_inclusions ADD CONSTRAINT rate_plan_inclusions_amount_check CHECK (quantity >= 1 AND allocated_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_plan_inclusions');
    }
};
