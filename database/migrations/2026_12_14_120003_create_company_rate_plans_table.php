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
        Schema::create('company_rate_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('rate_plan_id');
            $table->boolean('at_desk')->default(true);
            $table->boolean('in_portal')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'rate_plan_id']);
            $table->index('rate_plan_id');
        });

        // The plan link keeps its property, so a plan of another property can never be listed for a company.
        DB::statement('ALTER TABLE company_rate_plans ADD CONSTRAINT company_rate_plans_rate_plan_foreign FOREIGN KEY (rate_plan_id) REFERENCES rate_plans (id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE company_rate_plans ADD CONSTRAINT company_rate_plans_switch_check CHECK (at_desk OR in_portal)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION company_rate_plans_same_property() RETURNS trigger AS $$
            BEGIN
                IF (SELECT property_id FROM companies WHERE id = NEW.company_id)
                   <> (SELECT property_id FROM rate_plans WHERE id = NEW.rate_plan_id) THEN
                    RAISE EXCEPTION 'company_rate_plans must join a company and rate plan of the same property';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER company_rate_plans_same_property BEFORE INSERT OR UPDATE ON company_rate_plans FOR EACH ROW EXECUTE FUNCTION company_rate_plans_same_property()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS company_rate_plans_same_property ON company_rate_plans');
        DB::statement('DROP FUNCTION IF EXISTS company_rate_plans_same_property()');
        Schema::dropIfExists('company_rate_plans');
    }
};
