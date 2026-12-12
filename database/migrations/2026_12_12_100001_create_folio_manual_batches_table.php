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
        Schema::create('folio_manual_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('folio_id');
            $table->string('reason', 500);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 100);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['id', 'property_id'], 'folio_manual_batches_id_property_id_unique');
            $table->unique(['property_id', 'idempotency_key'], 'folio_manual_batches_property_key_unique');
            $table->index(['property_id', 'folio_id']);
        });

        DB::statement('ALTER TABLE folio_manual_batches ADD CONSTRAINT folio_manual_batches_folio_foreign FOREIGN KEY (folio_id, property_id) REFERENCES folios (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE folio_manual_batches ADD CONSTRAINT folio_manual_batches_reason_check CHECK (reason = btrim(reason) AND reason <> '')");
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION folio_manual_batches_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'folio_manual_batches are immutable';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER folio_manual_batches_immutable BEFORE UPDATE OR DELETE ON folio_manual_batches FOR EACH ROW EXECUTE FUNCTION folio_manual_batches_immutable()');

        Schema::table('folio_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('manual_batch_id')->nullable()->after('transfer_group_id');
            $table->index('manual_batch_id');
        });

        DB::statement('ALTER TABLE folio_lines ADD CONSTRAINT folio_lines_manual_batch_foreign FOREIGN KEY (manual_batch_id, property_id) REFERENCES folio_manual_batches (id, property_id) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE folio_lines DROP CONSTRAINT IF EXISTS folio_lines_manual_batch_foreign');
        Schema::table('folio_lines', function (Blueprint $table): void {
            $table->dropIndex(['manual_batch_id']);
            $table->dropColumn('manual_batch_id');
        });

        DB::statement('DROP TRIGGER IF EXISTS folio_manual_batches_immutable ON folio_manual_batches');
        DB::statement('DROP FUNCTION IF EXISTS folio_manual_batches_immutable()');
        Schema::dropIfExists('folio_manual_batches');
    }
};
