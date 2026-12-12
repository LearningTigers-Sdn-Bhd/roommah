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
        DB::statement('ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_id_property_id_unique UNIQUE (id, property_id)');

        Schema::create('folio_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('folio_id');
            $table->unsignedBigInteger('transaction_code_id');
            $table->uuid('posting_group');
            $table->string('kind', 20);
            $table->string('description');
            $table->string('notes', 255)->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_amount', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->date('posting_date');
            $table->date('service_date');
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('parent_line_id')->nullable();
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->uuid('transfer_group_id')->nullable();
            $table->string('idempotency_key');
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['id', 'property_id'], 'folio_lines_id_property_id_unique');
            $table->unique(['property_id', 'idempotency_key']);
            $table->index(['property_id', 'posting_group']);
            $table->index(['property_id', 'posting_date']);
            $table->index(['folio_id', 'posting_date']);
            $table->index(['folio_id', 'service_date']);
            $table->index('transaction_code_id');
            $table->index('parent_line_id');
            $table->index('reversal_of_id');
            $table->index('transfer_group_id');
            $table->index(['source_type', 'source_id']);
        });

        // Covering index so SUM(amount) per folio can run as an index-only scan.
        DB::statement('CREATE INDEX folio_lines_folio_id_amount_index ON folio_lines (folio_id) INCLUDE (amount)');

        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_folio_foreign FOREIGN KEY (folio_id, property_id) REFERENCES folios (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_transaction_code_foreign FOREIGN KEY (transaction_code_id, property_id) REFERENCES transaction_codes (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_parent_line_foreign FOREIGN KEY (parent_line_id, property_id) REFERENCES folio_lines (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_reversal_of_foreign FOREIGN KEY (reversal_of_id, property_id) REFERENCES folio_lines (id, property_id) ON DELETE RESTRICT');

        DB::statement("ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_kind_check CHECK (kind IN ('charge', 'payment', 'adjustment', 'tax'))");
        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_quantity_check CHECK (quantity >= 1)');
        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_service_date_check CHECK (service_date <= posting_date)');
        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_source_check CHECK ((source_type IS NULL) = (source_id IS NULL))');
        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_parent_check CHECK (parent_line_id IS NULL OR parent_line_id <> id)');
        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_reversal_check CHECK (reversal_of_id IS NULL OR reversal_of_id <> id)');
        DB::statement("ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_idempotency_key_check CHECK (btrim(idempotency_key) <> '')");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION folio_lines_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'folio_lines is an immutable ledger: post a reversal line instead';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER folio_lines_immutable BEFORE UPDATE OR DELETE ON folio_lines FOR EACH ROW EXECUTE FUNCTION folio_lines_immutable()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS folio_lines_immutable ON folio_lines');
        DB::statement('DROP FUNCTION IF EXISTS folio_lines_immutable()');
        Schema::dropIfExists('folio_lines');
        DB::statement('ALTER TABLE transaction_codes DROP CONSTRAINT IF EXISTS transaction_codes_id_property_id_unique');
    }
};
