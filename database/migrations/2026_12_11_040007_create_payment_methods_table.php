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
        Schema::create('payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('transaction_code_id')->unique()->constrained('transaction_codes')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('type', 30);
            $table->string('surcharge_type', 20)->default('none');
            $table->decimal('surcharge_value', 12, 2)->nullable();
            $table->foreignId('surcharge_charge_item_id')->nullable()->constrained('charge_items')->restrictOnDelete();
            $table->boolean('requires_reference')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['property_id', 'active', 'position']);
        });

        DB::statement('CREATE UNIQUE INDEX payment_methods_property_name_unique ON payment_methods (property_id, lower(name))');
        DB::statement("ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_type_check CHECK (type IN ('cash', 'card', 'bank_transfer', 'e_wallet', 'ota_collected', 'direct_bill', 'old_system', 'online'))");
        DB::statement("ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_surcharge_type_check CHECK (surcharge_type IN ('none', 'fixed', 'percent'))");
        DB::statement("ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_surcharge_complete_check CHECK ((surcharge_type = 'none' AND surcharge_value IS NULL AND surcharge_charge_item_id IS NULL) OR (surcharge_type IN ('fixed', 'percent') AND surcharge_value IS NOT NULL AND surcharge_charge_item_id IS NOT NULL))");
        DB::statement("ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_surcharge_value_check CHECK (surcharge_value IS NULL OR (surcharge_value > 0 AND (surcharge_type <> 'percent' OR surcharge_value <= 100)))");
        DB::statement("ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_name_check CHECK (name = btrim(name) AND name <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
