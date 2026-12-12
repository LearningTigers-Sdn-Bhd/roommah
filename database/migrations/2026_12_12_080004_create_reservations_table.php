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
        DB::statement('ALTER TABLE guests ADD CONSTRAINT guests_id_property_id_unique UNIQUE (id, property_id)');

        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('reference', 20);
            $table->string('short_code', 12);
            $table->string('status', 20)->default('confirmed');
            $table->unsignedBigInteger('booker_guest_id');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('group_name', 150)->nullable();
            $table->string('billing_mode', 20)->default('master_pays');
            $table->string('collected_taxes_payer', 10)->nullable();
            $table->unsignedBigInteger('booking_source_id');
            $table->foreignId('sales_person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('market_segment_id')->nullable();
            $table->string('external_reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancellation_requested_at')->nullable();
            $table->foreignId('cancellation_requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'reservations_id_property_id_unique');
            $table->unique(['property_id', 'reference']);
            $table->unique(['property_id', 'short_code']);
            $table->index(['property_id', 'status']);
            $table->index('booker_guest_id');
            $table->index('company_id');
            $table->index('booking_source_id');
            $table->index('sales_person_id');
            $table->index('market_segment_id');
            $table->index('created_by');
            $table->index('cancellation_requested_by');
        });

        // Composite foreign keys keep every reservation link inside the same property.
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_booker_guest_foreign FOREIGN KEY (booker_guest_id, property_id) REFERENCES guests (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_company_foreign FOREIGN KEY (company_id, property_id) REFERENCES companies (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_booking_source_foreign FOREIGN KEY (booking_source_id, property_id) REFERENCES booking_sources (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_market_segment_foreign FOREIGN KEY (market_segment_id, property_id) REFERENCES market_segments (id, property_id) ON DELETE SET NULL (market_segment_id)');

        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ('confirmed', 'in_house', 'completed', 'cancelled'))");
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_billing_mode_check CHECK (billing_mode IN ('master_pays', 'master_pays_all', 'each_pays'))");
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_collected_taxes_payer_check CHECK (collected_taxes_payer IS NULL OR collected_taxes_payer IN ('company', 'guest'))");
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_group_name_check CHECK (group_name IS NULL OR btrim(group_name) <> '')");
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_notes_check CHECK (notes IS NULL OR (btrim(notes) <> '' AND char_length(notes) <= 2000))");
        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_cancellation_request_check CHECK ((cancellation_requested_at IS NULL) = (cancellation_requested_by IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
        DB::statement('ALTER TABLE guests DROP CONSTRAINT IF EXISTS guests_id_property_id_unique');
    }
};
