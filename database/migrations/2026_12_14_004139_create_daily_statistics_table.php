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
        Schema::create('daily_statistics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->date('business_date');
            foreach (['rooms_available', 'rooms_sold', 'beds_available', 'beds_sold', 'complimentary_sold', 'arrivals', 'departures', 'no_shows', 'in_house_guests', 'in_house_adults', 'in_house_children', 'day_use_sold'] as $field) {
                $table->unsignedInteger($field);
            }
            $table->decimal('occupancy', 12, 2);
            foreach (['room_revenue', 'adr', 'revpar', 'day_use_revenue'] as $field) {
                $table->decimal($field, 12, 2);
            }
            $table->timestamps();
            $table->unique(['property_id', 'business_date']);
            $table->foreign(['property_id', 'business_date'])->references(['property_id', 'date'])->on('business_dates')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE daily_statistics ADD CONSTRAINT daily_statistics_counts_check CHECK (
                rooms_available >= 0 AND rooms_sold >= 0 AND beds_available >= 0 AND beds_sold >= 0
                AND complimentary_sold BETWEEN 0 AND rooms_sold::bigint + beds_sold
                AND arrivals >= 0 AND departures >= 0 AND no_shows >= 0 AND day_use_sold >= 0 AND occupancy >= 0
                AND in_house_adults >= 0 AND in_house_children >= 0 AND in_house_guests = in_house_adults::bigint + in_house_children
            )
            SQL);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION guard_daily_audit_snapshot() RETURNS trigger AS $$
            DECLARE
                target_property bigint;
                target_day date;
                date_status text;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    target_property := NEW.property_id;
                    target_day := NEW.business_date;
                ELSE
                    target_property := OLD.property_id;
                    target_day := OLD.business_date;
                    IF TG_OP = 'UPDATE' AND (NEW.property_id, NEW.business_date) IS DISTINCT FROM (target_property, target_day) THEN
                        RAISE EXCEPTION 'Cannot move an audit snapshot to a different date' USING ERRCODE = '23514';
                    END IF;
                END IF;

                SELECT status INTO date_status FROM business_dates
                    WHERE property_id = target_property AND date = target_day FOR SHARE;
                IF date_status IS DISTINCT FROM 'auditing' THEN
                    RAISE EXCEPTION 'Audit snapshots can only be written on an Auditing date' USING ERRCODE = '23514';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER daily_statistics_write_guard BEFORE INSERT OR UPDATE OR DELETE ON daily_statistics FOR EACH ROW EXECUTE FUNCTION guard_daily_audit_snapshot()');
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_statistics');
        DB::statement('DROP FUNCTION guard_daily_audit_snapshot()');
    }
};
