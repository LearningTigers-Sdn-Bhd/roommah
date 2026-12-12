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
        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_id_property_id_unique UNIQUE (id, property_id)');
        DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_id_property_id_unique UNIQUE (id, property_id)');

        Schema::create('reservation_units', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('reservation_id');
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('room_type_id');
            $table->unsignedBigInteger('whole_room_id')->nullable();
            $table->unsignedBigInteger('rate_plan_id');
            $table->date('arrival_date');
            $table->date('departure_date');
            $table->time('arrival_time');
            $table->time('departure_time');
            $table->unsignedSmallInteger('adults');
            $table->unsignedSmallInteger('children')->default(0);
            $table->string('status', 20)->default('confirmed');
            $table->string('stay_type', 20)->default('overnight');
            $table->unsignedBigInteger('discount_id')->nullable();
            $table->boolean('late_arrival_expected')->default(false);
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'reservation_units_id_property_id_unique');
            $table->unique(['id', 'reservation_id'], 'reservation_units_id_reservation_id_unique');
            $table->index(['property_id', 'room_type_id', 'status']);
            $table->index(['property_id', 'arrival_date']);
            $table->index('reservation_id');
            $table->index('whole_room_id');
            $table->index('rate_plan_id');
            $table->index('discount_id');
        });

        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_reservation_foreign FOREIGN KEY (reservation_id, property_id) REFERENCES reservations (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_room_type_foreign FOREIGN KEY (room_type_id, property_id) REFERENCES room_types (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_whole_room_foreign FOREIGN KEY (whole_room_id, property_id) REFERENCES rooms (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_rate_plan_foreign FOREIGN KEY (rate_plan_id, property_id) REFERENCES rate_plans (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_discount_foreign FOREIGN KEY (discount_id, property_id) REFERENCES discounts (id, property_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_status_check CHECK (status IN ('confirmed', 'checked_in', 'checked_out', 'cancelled', 'no_show'))");
        DB::statement("ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_stay_type_check CHECK (stay_type IN ('overnight', 'day_use'))");
        DB::statement("ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_dates_check CHECK (
            (stay_type = 'overnight' AND departure_date > arrival_date)
            OR (stay_type = 'day_use' AND departure_date = arrival_date)
        )");
        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_adults_check CHECK (adults >= 1 OR (adults = 0 AND children = 1))');
        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_checked_out_check CHECK (checked_out_at IS NULL OR checked_in_at IS NOT NULL)');
        DB::statement("ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_stay_timestamps_check CHECK (
            (status = 'checked_in' AND checked_in_at IS NOT NULL AND checked_out_at IS NULL)
            OR (status = 'checked_out' AND checked_in_at IS NOT NULL AND checked_out_at IS NOT NULL)
            OR (status IN ('confirmed', 'cancelled', 'no_show') AND checked_out_at IS NULL)
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_units');
        DB::statement('ALTER TABLE discounts DROP CONSTRAINT IF EXISTS discounts_id_property_id_unique');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT IF EXISTS rate_plans_id_property_id_unique');
    }
};
