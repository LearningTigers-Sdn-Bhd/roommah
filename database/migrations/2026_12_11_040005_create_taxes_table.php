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
        Schema::create('taxes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('transaction_code_id')->unique()->constrained('transaction_codes')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('code', 50);
            $table->string('rate_type', 20);
            $table->decimal('rate', 12, 2);
            $table->decimal('bed_rate', 12, 2)->nullable();
            $table->boolean('is_inclusive')->default(false);
            $table->boolean('foreign_guests_only')->default(false);
            $table->boolean('collect_at_check_in')->default(false);
            $table->boolean('can_be_waived')->default(false);
            $table->string('registration_number', 100)->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamps();

            $table->index(['property_id', 'enabled', 'name']);
        });

        DB::statement('CREATE UNIQUE INDEX taxes_property_name_unique ON taxes (property_id, lower(name))');
        DB::statement('CREATE UNIQUE INDEX taxes_property_code_unique ON taxes (property_id, lower(code))');
        DB::statement("ALTER TABLE taxes ADD CONSTRAINT taxes_rate_type_check CHECK (rate_type IN ('percent', 'flat'))");
        DB::statement("ALTER TABLE taxes ADD CONSTRAINT taxes_rate_check CHECK (rate > 0 AND (rate_type <> 'percent' OR rate <= 100))");
        DB::statement("ALTER TABLE taxes ADD CONSTRAINT taxes_bed_rate_check CHECK (bed_rate IS NULL OR (rate_type = 'flat' AND bed_rate >= 0))");
        DB::statement("ALTER TABLE taxes ADD CONSTRAINT taxes_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement("ALTER TABLE taxes ADD CONSTRAINT taxes_code_check CHECK (code = upper(code) AND code ~ '^[A-Z0-9]+(_[A-Z0-9]+)*$' AND char_length(code) <= 50)");
        DB::statement("ALTER TABLE taxes ADD CONSTRAINT taxes_registration_number_check CHECK (registration_number IS NULL OR (registration_number = btrim(registration_number) AND registration_number <> ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('taxes');
    }
};
