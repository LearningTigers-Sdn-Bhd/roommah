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
        Schema::create('night_audit_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('night_audit_id');
            $table->string('step', 40);
            $table->unsignedBigInteger('reservation_unit_id')->nullable();
            // A removed add-on must not erase the identity of the failed posting.
            $table->unsignedBigInteger('add_on_id')->nullable();
            $table->string('type', 40);
            $table->string('message');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('resolution_reason', 1000)->nullable();
            $table->timestamps();

            $table->index(['property_id', 'resolved_at']);
            $table->index('night_audit_id');
            $table->index('reservation_unit_id');
            $table->index('resolved_by');
        });

        DB::statement('ALTER TABLE night_audit_exceptions ADD CONSTRAINT night_audit_exceptions_audit_foreign FOREIGN KEY (night_audit_id, property_id) REFERENCES night_audits (id, property_id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE night_audit_exceptions ADD CONSTRAINT night_audit_exceptions_unit_foreign FOREIGN KEY (reservation_unit_id, property_id) REFERENCES reservation_units (id, property_id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE night_audit_exceptions ADD CONSTRAINT night_audit_exceptions_step_check CHECK (step IN ('resolve_missed_arrivals', 'resolve_overdue_departures', 'post_room_charges', 'post_scheduled_add_ons', 'update_room_statuses', 'snapshot_statistics', 'close_and_open_next'))");
        DB::statement("ALTER TABLE night_audit_exceptions ADD CONSTRAINT night_audit_exceptions_type_check CHECK (type IN ('missed_arrival', 'overdue_departure', 'room_charge', 'add_on', 'unexpected_error'))");
        DB::statement('ALTER TABLE night_audit_exceptions ADD CONSTRAINT night_audit_exceptions_resolved_check CHECK (resolved_at IS NOT NULL OR (resolved_by IS NULL AND resolution_reason IS NULL))');
        DB::statement("ALTER TABLE night_audit_exceptions ADD CONSTRAINT night_audit_exceptions_reason_check CHECK (resolution_reason IS NULL OR resolution_reason ~ '[^[:space:]]')");
        DB::statement('CREATE UNIQUE INDEX night_audit_exceptions_unit_unique ON night_audit_exceptions (night_audit_id, step, reservation_unit_id) WHERE add_on_id IS NULL AND reservation_unit_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX night_audit_exceptions_add_on_unique ON night_audit_exceptions (night_audit_id, step, add_on_id) WHERE add_on_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('night_audit_exceptions');
    }
};
