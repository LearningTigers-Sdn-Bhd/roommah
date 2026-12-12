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
        Schema::create('unit_add_ons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_unit_id')->constrained('reservation_units')->cascadeOnDelete();
            $table->foreignId('charge_item_id')->constrained('charge_items')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_amount', 12, 2);
            $table->date('service_date')->nullable();
            $table->foreignId('property_age_group_id')->nullable()->constrained('property_age_groups')->nullOnDelete();
            $table->foreignId('folio_line_id')->nullable()->constrained('folio_lines')->restrictOnDelete();
            $table->timestamps();

            $table->index('reservation_unit_id');
            $table->index('charge_item_id');
            $table->index('service_date');
            $table->index('property_age_group_id');
            $table->index('folio_line_id');
        });

        DB::statement('ALTER TABLE unit_add_ons ADD CONSTRAINT unit_add_ons_quantity_check CHECK (quantity >= 1)');
        DB::statement('ALTER TABLE unit_add_ons ADD CONSTRAINT unit_add_ons_unit_amount_check CHECK (unit_amount >= 0)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION unit_add_ons_guard_scope() RETURNS trigger AS $$
            DECLARE
                unit_property_id bigint;
                ref_property_id bigint;
            BEGIN
                SELECT property_id INTO unit_property_id FROM reservation_units WHERE id = NEW.reservation_unit_id;

                SELECT property_id INTO ref_property_id FROM charge_items WHERE id = NEW.charge_item_id;
                IF ref_property_id IS DISTINCT FROM unit_property_id THEN
                    RAISE EXCEPTION 'unit_add_ons.charge_item_id must belong to the same property as reservation_unit_id'
                        USING ERRCODE = '23503';
                END IF;

                IF NEW.property_age_group_id IS NOT NULL THEN
                    SELECT property_id INTO ref_property_id FROM property_age_groups WHERE id = NEW.property_age_group_id;
                    IF ref_property_id IS DISTINCT FROM unit_property_id THEN
                        RAISE EXCEPTION 'unit_add_ons.property_age_group_id must belong to the same property as reservation_unit_id'
                            USING ERRCODE = '23503';
                    END IF;
                END IF;

                IF NEW.folio_line_id IS NOT NULL THEN
                    SELECT property_id INTO ref_property_id FROM folio_lines WHERE id = NEW.folio_line_id;
                    IF ref_property_id IS DISTINCT FROM unit_property_id THEN
                        RAISE EXCEPTION 'unit_add_ons.folio_line_id must belong to the same property as reservation_unit_id'
                            USING ERRCODE = '23503';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER unit_add_ons_guard_scope BEFORE INSERT OR UPDATE ON unit_add_ons FOR EACH ROW EXECUTE FUNCTION unit_add_ons_guard_scope()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS unit_add_ons_guard_scope ON unit_add_ons');
        DB::statement('DROP FUNCTION IF EXISTS unit_add_ons_guard_scope()');
        Schema::dropIfExists('unit_add_ons');
    }
};
