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
        DB::statement('ALTER TABLE taxes ADD CONSTRAINT taxes_id_property_id_unique UNIQUE (id, property_id)');

        Schema::create('reservation_unit_tax_waivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->unsignedBigInteger('reservation_unit_id');
            $table->unsignedBigInteger('tax_id');
            $table->string('reason', 30);
            $table->string('paid_to', 60)->nullable();
            $table->string('reference', 60);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['reservation_unit_id', 'tax_id']);
            $table->index(['property_id', 'tax_id']);
        });

        DB::statement('ALTER TABLE reservation_unit_tax_waivers ADD CONSTRAINT reservation_unit_tax_waivers_unit_foreign FOREIGN KEY (reservation_unit_id, property_id) REFERENCES reservation_units (id, property_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE reservation_unit_tax_waivers ADD CONSTRAINT reservation_unit_tax_waivers_tax_foreign FOREIGN KEY (tax_id, property_id) REFERENCES taxes (id, property_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE reservation_unit_tax_waivers ADD CONSTRAINT reservation_unit_tax_waivers_reason_check CHECK (reason IN ('paid_elsewhere', 'guest_receipt'))");
        DB::statement("ALTER TABLE reservation_unit_tax_waivers ADD CONSTRAINT reservation_unit_tax_waivers_paid_to_check CHECK ((reason = 'paid_elsewhere') = (paid_to IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_unit_tax_waivers');
        DB::statement('ALTER TABLE taxes DROP CONSTRAINT IF EXISTS taxes_id_property_id_unique');
    }
};
