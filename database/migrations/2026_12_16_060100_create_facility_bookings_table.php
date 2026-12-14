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
        Schema::create('facility_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id');
            $table->foreignId('reservation_unit_id')->nullable();
            $table->foreignId('facility_id');
            $table->foreignId('folio_id');
            $table->foreignId('tour_rate_plan_id')->nullable();
            $table->date('booking_date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('children')->default(0);
            $table->boolean('private')->default(false);
            $table->boolean('included_in_package')->default(false);
            // Snapshot the price and both inputs to its quantity calculation, not the live settings.
            $table->decimal('unit_amount', 12, 2)->nullable();
            $table->string('booked_by', 16);
            $table->string('rate_basis', 16);
            $table->string('status', 16)->default('confirmed');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['property_id', 'booking_date']);
            $table->index(['facility_id', 'property_id', 'booking_date']);
            $table->index(['reservation_id', 'property_id']);
            $table->index(['reservation_unit_id', 'reservation_id']);
            $table->index(['folio_id', 'property_id']);
            $table->index(['tour_rate_plan_id', 'property_id']);
            $table->index('created_by');
            $table->index('cancelled_by');

            $table->foreign(['facility_id', 'property_id'], 'facility_bookings_facility_foreign')->references(['id', 'property_id'])->on('facilities')->restrictOnDelete();
            $table->foreign(['reservation_id', 'property_id'], 'facility_bookings_reservation_foreign')->references(['id', 'property_id'])->on('reservations')->cascadeOnDelete();
            $table->foreign(['reservation_unit_id', 'reservation_id'], 'facility_bookings_unit_foreign')->references(['id', 'reservation_id'])->on('reservation_units')->restrictOnDelete();
            $table->foreign(['folio_id', 'property_id'], 'facility_bookings_folio_property_foreign')->references(['id', 'property_id'])->on('folios')->restrictOnDelete();
            $table->foreign(['folio_id', 'reservation_id'], 'facility_bookings_folio_owner_foreign')->references(['id', 'reservation_id'])->on('folios')->restrictOnDelete();
            $table->foreign(['tour_rate_plan_id', 'property_id'], 'facility_bookings_tour_rate_plan_foreign')->references(['id', 'property_id'])->on('rate_plans')->restrictOnDelete();
        });

        $this->addChecks();
    }

    private function addChecks(): void
    {
        DB::statement("ALTER TABLE facility_bookings
            ADD CONSTRAINT facility_bookings_times_check CHECK (ends_at > starts_at),
            ADD CONSTRAINT facility_bookings_quantity_check CHECK (quantity > 0),
            ADD CONSTRAINT facility_bookings_children_check CHECK (children BETWEEN 0 AND quantity AND (children = 0 OR booked_by = 'person' OR tour_rate_plan_id IS NOT NULL)),
            ADD CONSTRAINT facility_bookings_unit_amount_check CHECK (unit_amount >= 0),
            ADD CONSTRAINT facility_bookings_booked_by_check CHECK (booked_by IN ('item', 'person')),
            ADD CONSTRAINT facility_bookings_rate_basis_check CHECK (rate_basis IN ('day', 'session', 'hour', 'each')),
            ADD CONSTRAINT facility_bookings_status_check CHECK (status IN ('tentative', 'confirmed', 'cancelled')),
            ADD CONSTRAINT facility_bookings_cancelled_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL) AND (cancelled_by IS NULL OR cancelled_at IS NOT NULL)),
            ADD CONSTRAINT facility_bookings_private_check CHECK (NOT private OR booked_by = 'person'),
            ADD CONSTRAINT facility_bookings_package_price_check CHECK (NOT included_in_package OR unit_amount IS NULL),
            ADD CONSTRAINT facility_bookings_tour_check CHECK (tour_rate_plan_id IS NULL OR (quantity > children AND unit_amount IS NOT NULL AND NOT private AND NOT included_in_package))");
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_bookings');
    }
};
