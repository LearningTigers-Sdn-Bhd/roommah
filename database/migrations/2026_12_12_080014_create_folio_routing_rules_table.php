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
        Schema::create('folio_routing_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_id')->constrained('reservations')->restrictOnDelete();
            $table->unsignedBigInteger('reservation_unit_id')->nullable();
            $table->string('category', 30)->nullable();
            $table->foreignId('transaction_code_id')->nullable()->constrained('transaction_codes')->restrictOnDelete();
            $table->unsignedBigInteger('target_folio_id');
            $table->string('source', 20);
            $table->timestamps();

            $table->index('reservation_unit_id');
            $table->index('transaction_code_id');
            $table->index('target_folio_id');
        });

        DB::statement('ALTER TABLE folio_routing_rules ADD CONSTRAINT folio_routing_rules_unit_foreign FOREIGN KEY (reservation_unit_id, reservation_id) REFERENCES reservation_units (id, reservation_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE folio_routing_rules ADD CONSTRAINT folio_routing_rules_target_folio_foreign FOREIGN KEY (target_folio_id, reservation_id) REFERENCES folios (id, reservation_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE folio_routing_rules ADD CONSTRAINT folio_routing_rules_category_check CHECK (category IS NULL OR category IN ('room', 'food_and_beverage', 'laundry', 'minibar', 'fee', 'transport', 'tax', 'discount', 'cash', 'card', 'bank_transfer', 'e_wallet', 'ota_collected', 'direct_bill', 'deposit', 'refund', 'adjustment', 'opening_balance', 'old_system', 'online', 'other'))");
        DB::statement("ALTER TABLE folio_routing_rules ADD CONSTRAINT folio_routing_rules_source_check CHECK (source IN ('billing_mode', 'manual'))");
        DB::statement('CREATE UNIQUE INDEX folio_routing_rules_selector_unique ON folio_routing_rules (reservation_id, reservation_unit_id, category, transaction_code_id) NULLS NOT DISTINCT');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION folio_routing_rules_guard_scope() RETURNS trigger AS $$
            DECLARE
                res_property_id bigint;
                code_property_id bigint;
            BEGIN
                IF NEW.transaction_code_id IS NOT NULL THEN
                    SELECT property_id INTO res_property_id FROM reservations WHERE id = NEW.reservation_id;
                    SELECT property_id INTO code_property_id FROM transaction_codes WHERE id = NEW.transaction_code_id;

                    IF code_property_id IS DISTINCT FROM res_property_id THEN
                        RAISE EXCEPTION 'folio_routing_rules.transaction_code_id must belong to the same property as reservation_id'
                            USING ERRCODE = '23503';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER folio_routing_rules_guard_scope BEFORE INSERT OR UPDATE ON folio_routing_rules FOR EACH ROW EXECUTE FUNCTION folio_routing_rules_guard_scope()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS folio_routing_rules_guard_scope ON folio_routing_rules');
        DB::statement('DROP FUNCTION IF EXISTS folio_routing_rules_guard_scope()');
        Schema::dropIfExists('folio_routing_rules');
    }
};
