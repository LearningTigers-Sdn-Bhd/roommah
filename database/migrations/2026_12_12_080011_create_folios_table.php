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
        Schema::create('folios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('reservation_unit_id')->nullable();
            $table->string('number', 40);
            $table->string('type', 20);
            $table->string('status', 20)->default('open');
            $table->unsignedBigInteger('payer_guest_id')->nullable();
            $table->unsignedBigInteger('payer_company_id')->nullable();
            $table->string('invoice_number', 40)->nullable();
            $table->string('legacy_number', 40)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'folios_id_property_id_unique');
            $table->unique(['id', 'reservation_id'], 'folios_id_reservation_id_unique');
            $table->unique(['property_id', 'number']);
            $table->index('reservation_id');
            $table->index('reservation_unit_id');
            $table->index(['property_id', 'payer_guest_id', 'status']);
            $table->index(['property_id', 'payer_company_id', 'status']);
        });

        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_reservation_foreign FOREIGN KEY (reservation_id, property_id) REFERENCES reservations (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_reservation_unit_foreign FOREIGN KEY (reservation_unit_id, reservation_id) REFERENCES reservation_units (id, reservation_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_payer_guest_foreign FOREIGN KEY (payer_guest_id, property_id) REFERENCES guests (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_payer_company_foreign FOREIGN KEY (payer_company_id, property_id) REFERENCES companies (id, property_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE folios ADD CONSTRAINT folios_type_check CHECK (type IN ('master', 'unit', 'third_party'))");
        DB::statement("ALTER TABLE folios ADD CONSTRAINT folios_status_check CHECK (status IN ('open', 'closed', 'voided'))");
        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_payer_check CHECK (payer_guest_id IS NULL OR payer_company_id IS NULL)');
        DB::statement("ALTER TABLE folios ADD CONSTRAINT folios_unit_check CHECK ((type = 'unit') = (reservation_unit_id IS NOT NULL))");
        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_closed_check CHECK (closed_by IS NULL OR closed_at IS NOT NULL)');

        DB::statement("CREATE UNIQUE INDEX folios_active_master_unique ON folios (reservation_id) WHERE type = 'master' AND status <> 'voided'");
        DB::statement("CREATE UNIQUE INDEX folios_active_unit_unique ON folios (reservation_unit_id) WHERE type = 'unit' AND status <> 'voided'");
    }

    public function down(): void
    {
        Schema::dropIfExists('folios');
    }
};
