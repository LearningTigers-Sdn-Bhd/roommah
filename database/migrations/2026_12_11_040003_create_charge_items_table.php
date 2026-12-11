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
        Schema::create('charge_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('transaction_code_id')->unique()->constrained('transaction_codes')->restrictOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->decimal('default_amount', 12, 2)->nullable();
            $table->string('charging_unit', 30);
            $table->boolean('allow_override')->default(true);
            $table->boolean('auto_add')->default(false);
            $table->boolean('auto_add_channels')->default(false);
            $table->boolean('housekeeping_item')->default(false);
            $table->boolean('needs_child_price_review')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['property_id', 'active', 'position']);
        });

        DB::statement('CREATE UNIQUE INDEX charge_items_property_name_unique ON charge_items (property_id, lower(name))');
        DB::statement("ALTER TABLE charge_items ADD CONSTRAINT charge_items_charging_unit_check CHECK (charging_unit IN ('per_item', 'per_night', 'per_stay', 'per_guest_night', 'per_guest'))");
        DB::statement('ALTER TABLE charge_items ADD CONSTRAINT charge_items_default_amount_check CHECK (default_amount IS NULL OR default_amount > 0)');
        DB::statement('ALTER TABLE charge_items ADD CONSTRAINT charge_items_open_amount_override_check CHECK (default_amount IS NOT NULL OR allow_override)');
        DB::statement('ALTER TABLE charge_items ADD CONSTRAINT charge_items_auto_add_check CHECK (NOT auto_add OR default_amount IS NOT NULL)');
        DB::statement('ALTER TABLE charge_items ADD CONSTRAINT charge_items_auto_add_channels_check CHECK (NOT auto_add_channels OR auto_add)');
        DB::statement("ALTER TABLE charge_items ADD CONSTRAINT charge_items_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement("ALTER TABLE charge_items ADD CONSTRAINT charge_items_description_check CHECK (description IS NULL OR (description = btrim(description) AND description <> ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_items');
    }
};
