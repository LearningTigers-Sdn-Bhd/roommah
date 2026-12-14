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
        Schema::create('unit_owners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('kind', 12)->default('individual');
            $table->string('name', 120);
            // Identity numbers use the encrypted cast, so the column holds ciphertext.
            $table->text('identity_number')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('registration_number', 40)->nullable();
            $table->string('pic_name', 120)->nullable();
            $table->text('pic_identity_number')->nullable();
            $table->string('pic_gender', 10)->nullable();
            $table->string('pic_phone', 40)->nullable();
            $table->string('pic_email')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'unit_owners_id_property_id_unique');
            $table->index(['property_id', 'archived_at']);
        });

        DB::statement("ALTER TABLE unit_owners ADD CONSTRAINT unit_owners_kind_check CHECK (kind IN ('individual', 'company'))");
        DB::statement("ALTER TABLE unit_owners ADD CONSTRAINT unit_owners_gender_check CHECK ((gender IS NULL OR gender IN ('male', 'female')) AND (pic_gender IS NULL OR pic_gender IN ('male', 'female')))");
        DB::statement("ALTER TABLE unit_owners ADD CONSTRAINT unit_owners_company_columns_check CHECK (kind = 'company' OR (registration_number IS NULL AND pic_name IS NULL AND pic_identity_number IS NULL AND pic_gender IS NULL AND pic_phone IS NULL AND pic_email IS NULL))");
        DB::statement("ALTER TABLE unit_owners ADD CONSTRAINT unit_owners_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement('CREATE UNIQUE INDEX unit_owners_active_name_unique ON unit_owners (property_id, lower(name)) WHERE archived_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_owners');
    }
};
