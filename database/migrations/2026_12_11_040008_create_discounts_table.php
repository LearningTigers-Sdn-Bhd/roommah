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
        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('transaction_code_id')->unique()->constrained('transaction_codes')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('type', 20);
            $table->decimal('value', 12, 2)->nullable();
            $table->boolean('allow_override')->default(false);
            $table->string('scope', 20);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['property_id', 'active', 'position']);
        });

        DB::statement('CREATE UNIQUE INDEX discounts_property_name_unique ON discounts (property_id, lower(name))');
        DB::statement("ALTER TABLE discounts ADD CONSTRAINT discounts_type_check CHECK (type IN ('percent', 'fixed', 'open'))");
        DB::statement("ALTER TABLE discounts ADD CONSTRAINT discounts_scope_check CHECK (scope IN ('room_only', 'all_charges', 'selected'))");
        DB::statement("ALTER TABLE discounts ADD CONSTRAINT discounts_value_check CHECK (
            (type = 'percent' AND value BETWEEN 1 AND 100 AND NOT allow_override)
            OR (type = 'fixed' AND value > 0)
            OR (type = 'open' AND value IS NULL AND allow_override)
        )");
        DB::statement("ALTER TABLE discounts ADD CONSTRAINT discounts_name_check CHECK (name = btrim(name) AND name <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('discounts');
    }
};
