<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A package is a rate plan that prices a whole fixed-length stay by arrival date. Zero fixed nights is a day package
     * (a tour). Existing pricing bases keep their rules: every package column is null on any other basis.
     */
    public function up(): void
    {
        Schema::table('rate_plans', function (Blueprint $table): void {
            $table->unsignedSmallInteger('fixed_nights')->nullable();
            $table->string('package_unit', 20)->nullable();
            $table->unsignedBigInteger('extra_night_rate_plan_id')->nullable();
            $table->unsignedBigInteger('extra_bed_night_rate_plan_id')->nullable();
            $table->string('drop_out_pricing', 20)->nullable();
            $table->unsignedBigInteger('tour_facility_id')->nullable();
            $table->decimal('single_supplement_percent', 5, 2)->nullable();
            $table->decimal('bed_single_supplement_percent', 5, 2)->nullable();
            $table->boolean('child_with_one_adult_pays_adult')->default(false);
        });

        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_extra_night_foreign FOREIGN KEY (extra_night_rate_plan_id, property_id) REFERENCES rate_plans (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_extra_bed_night_foreign FOREIGN KEY (extra_bed_night_rate_plan_id, property_id) REFERENCES rate_plans (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_tour_facility_foreign FOREIGN KEY (tour_facility_id, property_id) REFERENCES facilities (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_pricing_basis_check');
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_pricing_basis_check CHECK (pricing_basis IN ('per_room', 'per_guest', 'per_bed', 'day_use', 'package'))");
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_package_check CHECK (
            (pricing_basis = 'package' AND fixed_nights IS NOT NULL AND package_unit IS NOT NULL AND fixed_nights BETWEEN 0 AND 30 AND package_unit IN ('per_guest', 'per_room'))
            OR (pricing_basis <> 'package' AND fixed_nights IS NULL AND package_unit IS NULL)
        )");
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_package_changes_check CHECK (
            (drop_out_pricing IS NULL OR drop_out_pricing IN ('keep_price', 'reprice'))
            AND (pricing_basis = 'package' OR (drop_out_pricing IS NULL AND extra_night_rate_plan_id IS NULL AND extra_bed_night_rate_plan_id IS NULL
                AND tour_facility_id IS NULL AND single_supplement_percent IS NULL AND bed_single_supplement_percent IS NULL AND NOT child_with_one_adult_pays_adult))
            AND (extra_night_rate_plan_id IS NULL OR extra_night_rate_plan_id <> id)
            AND (extra_bed_night_rate_plan_id IS NULL OR extra_bed_night_rate_plan_id <> id)
            AND (tour_facility_id IS NULL OR fixed_nights = 0)
            AND (single_supplement_percent IS NULL OR single_supplement_percent BETWEEN 0 AND 500)
            AND (bed_single_supplement_percent IS NULL OR bed_single_supplement_percent BETWEEN 0 AND 500)
        )");

        Schema::create('package_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('rate_plan_id');
            $table->unsignedBigInteger('room_type_id')->nullable();
            $table->date('arrival_from');
            $table->date('arrival_to');
            $table->unsignedSmallInteger('min_pax')->nullable();
            $table->unsignedSmallInteger('max_pax')->nullable();
            $table->unsignedSmallInteger('min_guests')->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'package_prices_id_property_id_unique');
            $table->index(['rate_plan_id', 'room_type_id', 'arrival_from']);
        });

        DB::statement('ALTER TABLE package_prices ADD CONSTRAINT package_prices_rate_plan_foreign FOREIGN KEY (rate_plan_id, property_id) REFERENCES rate_plans (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE package_prices ADD CONSTRAINT package_prices_room_type_foreign FOREIGN KEY (room_type_id, property_id) REFERENCES room_types (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE package_prices ADD CONSTRAINT package_prices_check CHECK (arrival_from <= arrival_to AND amount >= 0)');
        DB::statement('ALTER TABLE package_prices ADD CONSTRAINT package_prices_pax_check CHECK (
            (min_pax IS NULL OR min_pax BETWEEN 1 AND 99) AND (max_pax IS NULL OR max_pax BETWEEN 1 AND 99)
            AND (min_pax IS NULL OR max_pax IS NULL OR min_pax <= max_pax) AND (min_guests IS NULL OR min_guests BETWEEN 1 AND 99)
        )');

        Schema::create('package_price_child_amounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('package_price_id');
            $table->foreignId('property_age_group_id')->constrained('property_age_groups')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['package_price_id', 'property_age_group_id']);
        });

        DB::statement('ALTER TABLE package_price_child_amounts ADD CONSTRAINT package_price_child_amounts_price_foreign FOREIGN KEY (package_price_id) REFERENCES package_prices (id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE package_price_child_amounts ADD CONSTRAINT package_price_child_amounts_amount_check CHECK (amount >= 0)');

        Schema::create('rate_plan_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('rate_plan_id');
            $table->unsignedBigInteger('facility_id');
            $table->unsignedBigInteger('facility_session_id')->nullable();
            $table->unsignedSmallInteger('day_offset')->default(0);
            $table->boolean('is_default_selected')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['rate_plan_id', 'position']);
        });

        DB::statement('ALTER TABLE rate_plan_activities ADD CONSTRAINT rate_plan_activities_rate_plan_foreign FOREIGN KEY (rate_plan_id, property_id) REFERENCES rate_plans (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE rate_plan_activities ADD CONSTRAINT rate_plan_activities_facility_foreign FOREIGN KEY (facility_id, property_id) REFERENCES facilities (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE rate_plan_activities ADD CONSTRAINT rate_plan_activities_day_check CHECK (day_offset BETWEEN 0 AND 60)');
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_plan_activities');
        Schema::dropIfExists('package_price_child_amounts');
        Schema::dropIfExists('package_prices');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_package_changes_check');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_package_check');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_pricing_basis_check');
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_pricing_basis_check CHECK (pricing_basis IN ('per_room', 'per_guest', 'per_bed', 'day_use'))");
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_tour_facility_foreign');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_extra_bed_night_foreign');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_extra_night_foreign');
        Schema::table('rate_plans', function (Blueprint $table): void {
            $table->dropColumn(['fixed_nights', 'package_unit', 'extra_night_rate_plan_id', 'extra_bed_night_rate_plan_id', 'drop_out_pricing',
                'tour_facility_id', 'single_supplement_percent', 'bed_single_supplement_percent', 'child_with_one_adult_pays_adult']);
        });
    }
};
