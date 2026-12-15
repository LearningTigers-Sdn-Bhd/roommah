<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The night audit posts facility bookings. A booking it cannot post becomes an exception linked to the booking.
 */
return new class extends Migration
{
    private const array STEPS = ['resolve_missed_arrivals', 'resolve_overdue_departures', 'post_room_charges', 'post_scheduled_add_ons',
        'post_facility_charges', 'update_room_statuses', 'snapshot_statistics', 'close_and_open_next'];

    private const array TYPES = ['missed_arrival', 'overdue_departure', 'room_charge', 'add_on', 'facility', 'unexpected_error'];

    public function up(): void
    {
        Schema::table('facility_bookings', function (Blueprint $table): void {
            $table->unique(['id', 'property_id']);
        });

        Schema::table('night_audit_exceptions', function (Blueprint $table): void {
            $table->unsignedBigInteger('facility_booking_id')->nullable()->after('add_on_id');
            $table->index('facility_booking_id');
            $table->foreign(['facility_booking_id', 'property_id'], 'night_audit_exceptions_facility_booking_foreign')
                ->references(['id', 'property_id'])->on('facility_bookings')->restrictOnDelete();
        });

        $this->replaceChecks(['claim_business_date', ...self::STEPS], self::STEPS, self::TYPES);
        DB::statement('CREATE UNIQUE INDEX night_audit_exceptions_facility_booking_unique ON night_audit_exceptions (night_audit_id, step, facility_booking_id) WHERE facility_booking_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS night_audit_exceptions_facility_booking_unique');
        $steps = array_values(array_diff(self::STEPS, ['post_facility_charges']));
        $this->replaceChecks(['claim_business_date', ...$steps], $steps, array_values(array_diff(self::TYPES, ['facility'])));

        Schema::table('night_audit_exceptions', function (Blueprint $table): void {
            $table->dropForeign('night_audit_exceptions_facility_booking_foreign');
            $table->dropIndex(['facility_booking_id']);
            $table->dropColumn('facility_booking_id');
        });

        Schema::table('facility_bookings', function (Blueprint $table): void {
            $table->dropUnique(['id', 'property_id']);
        });
    }

    /**
     * @param  list<string>  $auditSteps
     * @param  list<string>  $exceptionSteps
     * @param  list<string>  $types
     */
    private function replaceChecks(array $auditSteps, array $exceptionSteps, array $types): void
    {
        $in = static fn (array $values): string => "'".implode("', '", $values)."'";

        DB::statement('ALTER TABLE night_audit_steps DROP CONSTRAINT night_audit_steps_step_check');
        DB::statement('ALTER TABLE night_audit_steps ADD CONSTRAINT night_audit_steps_step_check CHECK (step IN ('.$in($auditSteps).'))');
        DB::statement('ALTER TABLE night_audit_exceptions DROP CONSTRAINT night_audit_exceptions_step_check');
        DB::statement('ALTER TABLE night_audit_exceptions ADD CONSTRAINT night_audit_exceptions_step_check CHECK (step IN ('.$in($exceptionSteps).'))');
        DB::statement('ALTER TABLE night_audit_exceptions DROP CONSTRAINT night_audit_exceptions_type_check');
        DB::statement('ALTER TABLE night_audit_exceptions ADD CONSTRAINT night_audit_exceptions_type_check CHECK (type IN ('.$in($types).'))');
    }
};
