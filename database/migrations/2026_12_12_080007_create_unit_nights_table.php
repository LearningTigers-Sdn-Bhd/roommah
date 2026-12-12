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
        Schema::create('unit_nights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_unit_id')->constrained('reservation_units')->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('rate_plan_id')->constrained('rate_plans')->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->restrictOnDelete();
            $table->foreignId('bed_id')->nullable()->constrained('beds')->restrictOnDelete();
            $table->decimal('base_amount', 12, 2)->default(0);
            $table->decimal('extra_amount', 12, 2)->default(0);
            $table->decimal('supplement_amount', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('override_amount', 12, 2)->nullable();
            $table->decimal('amount', 12, 2)->default(0);

            $table->unique(['reservation_unit_id', 'date']);
            $table->index('date');
            $table->index('rate_plan_id');
            $table->index('room_id');
            $table->index('bed_id');
        });

        DB::statement('ALTER TABLE unit_nights ADD CONSTRAINT unit_nights_amounts_check CHECK (base_amount >= 0 AND extra_amount >= 0 AND supplement_amount >= 0 AND discount_amount >= 0)');
        DB::statement('ALTER TABLE unit_nights ADD CONSTRAINT unit_nights_override_amount_check CHECK (override_amount IS NULL OR override_amount >= 0)');
        DB::statement('ALTER TABLE unit_nights ADD CONSTRAINT unit_nights_amount_total_check CHECK (amount = COALESCE(override_amount, base_amount + extra_amount + supplement_amount - discount_amount))');
        DB::statement('ALTER TABLE unit_nights ADD CONSTRAINT unit_nights_room_or_bed_check CHECK (room_id IS NULL OR bed_id IS NULL)');

        // A room or bed can be assigned to at most one unit night per date. Cancel and no-show clear room_id/bed_id.
        DB::statement('CREATE UNIQUE INDEX unit_nights_room_date_unique ON unit_nights (room_id, date) WHERE room_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX unit_nights_bed_date_unique ON unit_nights (bed_id, date) WHERE bed_id IS NOT NULL');

        // Keep rate_plan_id, room_id and bed_id inside the unit's property, and prevent a room and its beds colliding.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION unit_nights_guard_scope() RETURNS trigger AS $$
            DECLARE
                unit_property_id bigint;
                bed_room_id bigint;
                ref_property_id bigint;
            BEGIN
                SELECT property_id INTO unit_property_id FROM reservation_units WHERE id = NEW.reservation_unit_id;

                SELECT property_id INTO ref_property_id FROM rate_plans WHERE id = NEW.rate_plan_id;
                IF ref_property_id IS DISTINCT FROM unit_property_id THEN
                    RAISE EXCEPTION 'unit_nights.rate_plan_id must belong to the same property as reservation_unit_id'
                        USING ERRCODE = '23503';
                END IF;

                IF NEW.room_id IS NOT NULL THEN
                    SELECT property_id INTO ref_property_id FROM rooms WHERE id = NEW.room_id;
                    IF ref_property_id IS DISTINCT FROM unit_property_id THEN
                        RAISE EXCEPTION 'unit_nights.room_id must belong to the same property as reservation_unit_id'
                            USING ERRCODE = '23503';
                    END IF;

                    IF EXISTS (
                        SELECT 1 FROM unit_nights un
                        INNER JOIN beds b ON b.id = un.bed_id
                        WHERE b.room_id = NEW.room_id AND un.date = NEW.date AND un.id IS DISTINCT FROM NEW.id
                    ) THEN
                        RAISE EXCEPTION 'room_id cannot be assigned on a date where one of its beds is assigned'
                            USING ERRCODE = '23505';
                    END IF;
                END IF;

                IF NEW.bed_id IS NOT NULL THEN
                    SELECT b.room_id, r.property_id INTO bed_room_id, ref_property_id
                    FROM beds b
                    INNER JOIN rooms r ON r.id = b.room_id
                    WHERE b.id = NEW.bed_id;

                    IF ref_property_id IS DISTINCT FROM unit_property_id THEN
                        RAISE EXCEPTION 'unit_nights.bed_id must belong to the same property as reservation_unit_id'
                            USING ERRCODE = '23503';
                    END IF;

                    IF EXISTS (
                        SELECT 1 FROM unit_nights un
                        WHERE un.room_id = bed_room_id AND un.date = NEW.date AND un.id IS DISTINCT FROM NEW.id
                    ) THEN
                        RAISE EXCEPTION 'bed_id cannot be assigned on a date where its room is assigned'
                            USING ERRCODE = '23505';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER unit_nights_guard_scope BEFORE INSERT OR UPDATE ON unit_nights FOR EACH ROW EXECUTE FUNCTION unit_nights_guard_scope()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS unit_nights_guard_scope ON unit_nights');
        DB::statement('DROP FUNCTION IF EXISTS unit_nights_guard_scope()');
        DB::statement('DROP INDEX IF EXISTS unit_nights_bed_date_unique');
        DB::statement('DROP INDEX IF EXISTS unit_nights_room_date_unique');
        Schema::dropIfExists('unit_nights');
    }
};
