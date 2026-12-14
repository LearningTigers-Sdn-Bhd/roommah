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
        DB::statement('ALTER TABLE business_dates ADD CONSTRAINT business_dates_id_property_id_unique UNIQUE (id, property_id)');

        Schema::create('night_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('business_date_id')->unique();
            $table->string('trigger', 20);
            $table->string('status', 20);
            $table->unsignedInteger('attempt')->default(1);
            $table->uuid('owner_token');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('run_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('forced')->default(false);
            $table->text('force_reason')->nullable();
            $table->timestamps();

            $table->unique(['id', 'property_id']);
            $table->index(['property_id', 'started_at']);
            $table->index('run_by');
        });

        DB::statement('ALTER TABLE night_audits ADD CONSTRAINT night_audits_date_foreign FOREIGN KEY (business_date_id, property_id) REFERENCES business_dates (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE night_audits ADD CONSTRAINT night_audits_trigger_check CHECK (trigger IN ('scheduled', 'manual'))");
        DB::statement("ALTER TABLE night_audits ADD CONSTRAINT night_audits_status_check CHECK (status IN ('running', 'completed', 'failed'))");
        DB::statement('ALTER TABLE night_audits ADD CONSTRAINT night_audits_attempt_check CHECK (attempt > 0)');
        DB::statement("ALTER TABLE night_audits ADD CONSTRAINT night_audits_completed_check CHECK ((status = 'completed') = (completed_at IS NOT NULL))");
        DB::statement("ALTER TABLE night_audits ADD CONSTRAINT night_audits_force_reason_check CHECK (forced = (force_reason IS NOT NULL) AND (force_reason IS NULL OR force_reason ~ '[^[:space:]]'))");
        DB::statement("CREATE UNIQUE INDEX night_audits_one_active_per_property ON night_audits (property_id) WHERE status IN ('running', 'failed')");
    }

    public function down(): void
    {
        Schema::dropIfExists('night_audits');
        DB::statement('ALTER TABLE business_dates DROP CONSTRAINT IF EXISTS business_dates_id_property_id_unique');
    }
};
