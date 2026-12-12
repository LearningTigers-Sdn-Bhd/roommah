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
        Schema::ensureExtensionExists('btree_gist');

        Schema::create('unit_day_uses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_unit_id')->unique()->constrained('reservation_units')->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('room_id')->nullable()->constrained('rooms')->restrictOnDelete();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('hours');
            $table->decimal('amount', 12, 2);
            $table->decimal('override_amount', 12, 2)->nullable();
            $table->timestamp('released_at')->nullable();
            $table->time('vacated_at')->nullable();
            $table->timestamps();

            $table->index(['date', 'room_id']);
        });

        DB::statement('ALTER TABLE unit_day_uses ADD CONSTRAINT unit_day_uses_times_check CHECK (ends_at > starts_at)');
        DB::statement('ALTER TABLE unit_day_uses ADD CONSTRAINT unit_day_uses_hours_check CHECK (hours BETWEEN 1 AND 24)');
        DB::statement('ALTER TABLE unit_day_uses ADD CONSTRAINT unit_day_uses_hours_match_check CHECK (ends_at - starts_at = make_interval(hours => hours))');
        DB::statement('ALTER TABLE unit_day_uses ADD CONSTRAINT unit_day_uses_amount_check CHECK (amount >= 0)');
        DB::statement('ALTER TABLE unit_day_uses ADD CONSTRAINT unit_day_uses_override_amount_check CHECK (override_amount IS NULL OR (override_amount >= 0 AND amount = override_amount))');
        DB::statement('ALTER TABLE unit_day_uses ADD CONSTRAINT unit_day_uses_vacated_at_check CHECK (vacated_at IS NULL OR (vacated_at >= starts_at AND vacated_at < ends_at))');
        DB::statement('ALTER TABLE unit_day_uses ADD CONSTRAINT unit_day_uses_no_overlap EXCLUDE USING gist (room_id WITH =, tsrange(date + starts_at, date + COALESCE(vacated_at, ends_at)) WITH &&) WHERE (room_id IS NOT NULL AND released_at IS NULL)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION unit_day_uses_guard_scope() RETURNS trigger AS $$
            DECLARE
                unit_property_id bigint;
                room_property_id bigint;
            BEGIN
                IF NEW.room_id IS NOT NULL THEN
                    SELECT property_id INTO unit_property_id FROM reservation_units WHERE id = NEW.reservation_unit_id;
                    SELECT property_id INTO room_property_id FROM rooms WHERE id = NEW.room_id;

                    IF room_property_id IS DISTINCT FROM unit_property_id THEN
                        RAISE EXCEPTION 'unit_day_uses.room_id must belong to the same property as reservation_unit_id'
                            USING ERRCODE = '23503';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER unit_day_uses_guard_scope BEFORE INSERT OR UPDATE ON unit_day_uses FOR EACH ROW EXECUTE FUNCTION unit_day_uses_guard_scope()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS unit_day_uses_guard_scope ON unit_day_uses');
        DB::statement('DROP FUNCTION IF EXISTS unit_day_uses_guard_scope()');
        Schema::dropIfExists('unit_day_uses');
    }
};
