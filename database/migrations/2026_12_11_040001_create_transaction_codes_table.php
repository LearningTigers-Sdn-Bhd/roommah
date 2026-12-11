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
        Schema::create('transaction_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('system_key', 100)->nullable();
            $table->string('code', 54);
            $table->string('name', 100);
            $table->string('kind', 20);
            $table->string('category', 30);
            $table->string('gl_account_code', 100)->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['property_id', 'code']);
            $table->index(['property_id', 'kind', 'category', 'active']);
        });

        DB::statement('CREATE UNIQUE INDEX transaction_codes_system_key_unique ON transaction_codes (property_id, system_key) WHERE system_key IS NOT NULL');
        DB::statement("ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_kind_check CHECK (kind IN ('charge', 'payment', 'adjustment', 'tax'))");
        DB::statement("ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_category_check CHECK (category IN ('room', 'food_and_beverage', 'laundry', 'minibar', 'fee', 'tax', 'discount', 'cash', 'card', 'bank_transfer', 'e_wallet', 'ota_collected', 'direct_bill', 'deposit', 'refund', 'adjustment', 'opening_balance', 'old_system', 'online', 'other'))");
        DB::statement("ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_code_check CHECK (code = upper(code) AND code ~ '^[A-Z0-9]+(_[A-Z0-9]+)*$' AND char_length(code) <= 54 AND (char_length(code) <= 20 OR left(code, 4) = 'TAX_'))");
        DB::statement("ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement("ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_system_key_check CHECK (system_key IS NULL OR (system_key = btrim(system_key) AND system_key <> ''))");
        DB::statement("ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_gl_account_code_check CHECK (gl_account_code IS NULL OR (gl_account_code = btrim(gl_account_code) AND gl_account_code <> ''))");
        DB::statement('ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_system_identity_check CHECK ((is_system AND system_key IS NOT NULL) OR (NOT is_system AND system_key IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_codes');
    }
};
