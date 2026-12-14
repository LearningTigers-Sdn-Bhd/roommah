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
        Schema::create('owner_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('unit_owner_id');
            $table->date('month');
            $table->unsignedSmallInteger('revision');
            $table->string('status', 10);
            $table->string('revenue_base', 12);
            $table->decimal('total_revenue', 12, 2);
            $table->decimal('total_costs', 12, 2);
            $table->decimal('total_net', 12, 2);
            $table->decimal('owner_amount', 12, 2);
            $table->decimal('operator_amount', 12, 2);
            $table->char('currency', 3);
            $table->jsonb('snapshot');
            $table->timestamp('issued_at');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'unit_owner_id', 'month', 'revision'], 'owner_statements_revision_unique');
            $table->index(['property_id', 'month']);
            $table->index('unit_owner_id');
            $table->index('issued_by');
            $table->index('voided_by');
        });

        DB::statement('ALTER TABLE owner_statements ADD CONSTRAINT owner_statements_owner_foreign FOREIGN KEY (unit_owner_id, property_id) REFERENCES unit_owners (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE owner_statements ADD CONSTRAINT owner_statements_month_check CHECK (month = date_trunc('month', month)::date)");
        DB::statement("ALTER TABLE owner_statements ADD CONSTRAINT owner_statements_status_check CHECK (status IN ('issued', 'superseded', 'voided'))");
        DB::statement("ALTER TABLE owner_statements ADD CONSTRAINT owner_statements_base_check CHECK (revenue_base IN ('before_ota', 'after_ota'))");
        DB::statement("ALTER TABLE owner_statements ADD CONSTRAINT owner_statements_superseded_check CHECK ((status = 'superseded') = (superseded_at IS NOT NULL))");
        DB::statement("ALTER TABLE owner_statements ADD CONSTRAINT owner_statements_voided_check CHECK ((status = 'voided') = (voided_at IS NOT NULL) AND (status <> 'voided' OR (voided_by IS NOT NULL AND btrim(coalesce(void_reason, '')) <> '')))");
        // The figures always add up: net is revenue less costs, and the two shares make the net.
        DB::statement('ALTER TABLE owner_statements ADD CONSTRAINT owner_statements_net_check CHECK (total_net = total_revenue - total_costs AND owner_amount + operator_amount = total_net)');
        // At most one active statement per owner and month. A second issue cannot slip in.
        DB::statement("CREATE UNIQUE INDEX owner_statements_one_issued ON owner_statements (property_id, unit_owner_id, month) WHERE status = 'issued'");

        // An issued statement is frozen. Only its status may move on, and only from issued to superseded or voided.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION owner_statements_frozen() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'owner_statements rows are never deleted' USING ERRCODE = '55000';
                END IF;
                IF NEW.property_id IS DISTINCT FROM OLD.property_id OR NEW.unit_owner_id IS DISTINCT FROM OLD.unit_owner_id
                    OR NEW.month IS DISTINCT FROM OLD.month OR NEW.revision IS DISTINCT FROM OLD.revision
                    OR NEW.revenue_base IS DISTINCT FROM OLD.revenue_base OR NEW.total_revenue IS DISTINCT FROM OLD.total_revenue
                    OR NEW.total_costs IS DISTINCT FROM OLD.total_costs OR NEW.total_net IS DISTINCT FROM OLD.total_net
                    OR NEW.owner_amount IS DISTINCT FROM OLD.owner_amount OR NEW.operator_amount IS DISTINCT FROM OLD.operator_amount
                    OR NEW.currency IS DISTINCT FROM OLD.currency OR NEW.snapshot IS DISTINCT FROM OLD.snapshot
                    OR NEW.issued_at IS DISTINCT FROM OLD.issued_at OR NEW.issued_by IS DISTINCT FROM OLD.issued_by THEN
                    RAISE EXCEPTION 'an issued owner statement cannot be changed' USING ERRCODE = '55000';
                END IF;
                IF NEW.status IS DISTINCT FROM OLD.status AND OLD.status <> 'issued' THEN
                    RAISE EXCEPTION 'only an issued owner statement can be superseded or voided' USING ERRCODE = '55000';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER owner_statements_frozen BEFORE UPDATE OR DELETE ON owner_statements FOR EACH ROW EXECUTE FUNCTION owner_statements_frozen()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS owner_statements_frozen ON owner_statements');
        DB::statement('DROP FUNCTION IF EXISTS owner_statements_frozen()');
        Schema::dropIfExists('owner_statements');
    }
};
