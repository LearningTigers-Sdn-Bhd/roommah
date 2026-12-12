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
        Schema::create('rate_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->boolean('is_complimentary')->default(false);
            $table->string('pricing_basis', 20);
            $table->decimal('extra_adult_amount', 12, 2)->default(0);
            $table->decimal('extra_child_amount', 12, 2)->default(0);
            $table->decimal('single_supplement', 12, 2)->default(0);
            $table->foreignId('parent_rate_plan_id')->nullable()->constrained('rate_plans')->restrictOnDelete();
            $table->string('derivation', 10)->nullable();
            $table->decimal('derivation_value', 12, 2)->nullable();
            $table->unsignedSmallInteger('day_use_min_hours')->nullable();
            $table->unsignedSmallInteger('day_use_max_hours')->nullable();
            $table->time('day_use_from')->nullable();
            $table->time('day_use_until')->nullable();
            $table->string('early_departure_policy', 30)->default('charge_full');
            $table->unsignedSmallInteger('min_rooms')->nullable();
            $table->unsignedSmallInteger('max_rooms')->nullable();
            $table->foreignId('group_rate_plan_id')->nullable()->constrained('rate_plans')->nullOnDelete();
            $table->boolean('needs_child_price_review')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'archived_at', 'position']);
            $table->index('parent_rate_plan_id');
            $table->index('group_rate_plan_id');
        });

        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_pricing_basis_check CHECK (pricing_basis IN ('per_room', 'per_guest', 'per_bed', 'day_use'))");
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_early_departure_policy_check CHECK (early_departure_policy IN ('charge_full', 'charge_used_nights'))");
        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_amounts_check CHECK (extra_adult_amount >= 0 AND extra_child_amount >= 0 AND single_supplement >= 0)');
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_derivation_check CHECK (derivation IS NULL OR derivation IN ('percent', 'amount'))");
        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_derivation_complete_check CHECK ((parent_rate_plan_id IS NULL AND derivation IS NULL AND derivation_value IS NULL) OR (parent_rate_plan_id IS NOT NULL AND derivation IS NOT NULL AND derivation_value IS NOT NULL AND parent_rate_plan_id <> id))');
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_derivation_percent_check CHECK (derivation IS DISTINCT FROM 'percent' OR derivation_value > -100)");
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_day_use_check CHECK (
            (pricing_basis = 'day_use'
                AND parent_rate_plan_id IS NULL
                AND day_use_min_hours IS NOT NULL AND day_use_max_hours IS NOT NULL
                AND day_use_min_hours BETWEEN 1 AND 24 AND day_use_max_hours BETWEEN 1 AND 24
                AND day_use_min_hours <= day_use_max_hours
                AND ((day_use_from IS NULL AND day_use_until IS NULL)
                    OR (day_use_from IS NOT NULL AND day_use_until IS NOT NULL AND day_use_from < day_use_until)))
            OR (pricing_basis <> 'day_use'
                AND day_use_min_hours IS NULL AND day_use_max_hours IS NULL
                AND day_use_from IS NULL AND day_use_until IS NULL)
        )");
        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_room_limits_check CHECK ((min_rooms IS NULL OR min_rooms BETWEEN 1 AND 200) AND (max_rooms IS NULL OR max_rooms BETWEEN 1 AND 200) AND (min_rooms IS NULL OR max_rooms IS NULL OR min_rooms <= max_rooms))');
        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_group_rate_plan_check CHECK (group_rate_plan_id IS NULL OR (group_rate_plan_id <> id AND max_rooms IS NOT NULL))');
        DB::statement('CREATE UNIQUE INDEX rate_plans_active_name_unique ON rate_plans (property_id, lower(name)) WHERE archived_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_plans');
    }
};
