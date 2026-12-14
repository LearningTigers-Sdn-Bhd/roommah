<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** An event is a bill for people who are not staying. A folio belongs to a reservation or to an event, never both. */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->string('name', 150);
            $table->unsignedBigInteger('payer_guest_id')->nullable();
            $table->unsignedBigInteger('payer_company_id')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'events_id_property_id_unique');
            $table->unique(['property_id', 'number']);
            $table->index(['property_id', 'starts_on']);
        });

        DB::statement('ALTER TABLE events ADD CONSTRAINT events_payer_guest_foreign FOREIGN KEY (payer_guest_id, property_id) REFERENCES guests (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_payer_company_foreign FOREIGN KEY (payer_company_id, property_id) REFERENCES companies (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_payer_check CHECK ((payer_guest_id IS NULL) <> (payer_company_id IS NULL))');
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_dates_check CHECK (ends_on >= starts_on)');
        DB::statement("ALTER TABLE events ADD CONSTRAINT events_status_check CHECK (status IN ('tentative', 'confirmed', 'completed', 'cancelled'))");
        DB::statement("ALTER TABLE events ADD CONSTRAINT events_cancelled_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))");

        DB::statement('ALTER TABLE document_sequences DROP CONSTRAINT document_sequences_type_check');
        DB::statement("ALTER TABLE document_sequences ADD CONSTRAINT document_sequences_type_check CHECK (type IN ('reservation', 'registration_card', 'folio', 'receipt', 'invoice', 'credit_note', 'event'))");

        Schema::table('folios', function (Blueprint $table): void {
            $table->unsignedBigInteger('reservation_id')->nullable()->change();
            $table->unsignedBigInteger('event_id')->nullable()->after('reservation_id');
            $table->unique(['id', 'event_id'], 'folios_id_event_id_unique');
        });

        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_event_foreign FOREIGN KEY (event_id, property_id) REFERENCES events (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE folios DROP CONSTRAINT folios_type_check');
        DB::statement("ALTER TABLE folios ADD CONSTRAINT folios_type_check CHECK (type IN ('master', 'unit', 'third_party', 'event'))");
        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_owner_check CHECK ((reservation_id IS NULL) <> (event_id IS NULL))');
        DB::statement("ALTER TABLE folios ADD CONSTRAINT folios_event_check CHECK ((type = 'event') = (event_id IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX folios_active_event_unique ON folios (event_id) WHERE event_id IS NOT NULL AND status <> 'voided'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX folios_active_event_unique');
        DB::statement('ALTER TABLE folios DROP CONSTRAINT folios_event_check');
        DB::statement('ALTER TABLE folios DROP CONSTRAINT folios_owner_check');
        DB::statement('ALTER TABLE folios DROP CONSTRAINT folios_type_check');
        DB::statement("ALTER TABLE folios ADD CONSTRAINT folios_type_check CHECK (type IN ('master', 'unit', 'third_party'))");
        DB::statement('ALTER TABLE folios DROP CONSTRAINT folios_event_foreign');
        Schema::table('folios', function (Blueprint $table): void {
            $table->dropUnique('folios_id_event_id_unique');
            $table->dropColumn('event_id');
            $table->unsignedBigInteger('reservation_id')->nullable(false)->change();
        });
        DB::statement('ALTER TABLE document_sequences DROP CONSTRAINT document_sequences_type_check');
        DB::statement("ALTER TABLE document_sequences ADD CONSTRAINT document_sequences_type_check CHECK (type IN ('reservation', 'registration_card', 'folio', 'receipt', 'invoice', 'credit_note'))");
        Schema::dropIfExists('events');
    }
};
