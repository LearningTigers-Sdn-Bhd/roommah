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
        Schema::create('night_audit_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('night_audit_id');
            $table->string('step', 40);
            $table->string('status', 20);
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedBigInteger('cursor_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->unique(['night_audit_id', 'step']);
            $table->index('property_id');
        });

        DB::statement('ALTER TABLE night_audit_steps ADD CONSTRAINT night_audit_steps_audit_foreign FOREIGN KEY (night_audit_id, property_id) REFERENCES night_audits (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE night_audit_steps ADD CONSTRAINT night_audit_steps_step_check CHECK (step IN ('claim_business_date', 'resolve_missed_arrivals', 'resolve_overdue_departures', 'post_room_charges', 'post_scheduled_add_ons', 'update_room_statuses', 'snapshot_statistics', 'close_and_open_next'))");
        DB::statement("ALTER TABLE night_audit_steps ADD CONSTRAINT night_audit_steps_status_check CHECK (status IN ('running', 'completed', 'failed'))");
        DB::statement('ALTER TABLE night_audit_steps ADD CONSTRAINT night_audit_steps_counts_check CHECK (processed_count >= 0 AND failed_count >= 0)');
        DB::statement("ALTER TABLE night_audit_steps ADD CONSTRAINT night_audit_steps_finished_check CHECK ((status = 'running') = (finished_at IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('night_audit_steps');
    }
};
