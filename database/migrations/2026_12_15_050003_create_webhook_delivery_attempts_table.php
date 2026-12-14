<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per try. Append-only: a trigger refuses every update and delete, except the retention command,
 * which opts in for one transaction with a session setting (see webhooks:prune).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('webhook_delivery_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('attempt');
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('error', 200)->nullable();
            $table->unsignedInteger('duration_ms');
            $table->timestamp('attempted_at');
            $table->unique(['webhook_delivery_id', 'attempt']);
        });

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION webhook_delivery_attempts_append_only() RETURNS trigger AS $$
            BEGIN
                IF current_setting('roommah.webhook_prune', true) = 'on' THEN
                    RETURN OLD;
                END IF;
                RAISE EXCEPTION 'webhook_delivery_attempts is append-only';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER webhook_delivery_attempts_append_only BEFORE UPDATE OR DELETE ON webhook_delivery_attempts FOR EACH ROW EXECUTE FUNCTION webhook_delivery_attempts_append_only()');
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_delivery_attempts');
        DB::statement('DROP FUNCTION IF EXISTS webhook_delivery_attempts_append_only()');
    }
};
