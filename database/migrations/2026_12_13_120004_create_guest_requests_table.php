<?php

declare(strict_types=1);

use App\Actions\Staff\SyncPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_unit_id')->nullable()->constrained('reservation_units')->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('source', 20);
            $table->string('details', 1000);
            $table->string('status', 20)->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('opened_at');
            $table->date('opened_business_date');
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->date('resolved_business_date')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution_note', 500)->nullable();
            $table->string('external_reference', 100)->nullable();
            $table->timestamps();

            $table->index(['property_id', 'status']);
            $table->index(['property_id', 'type', 'resolved_business_date']);
            $table->index('reservation_unit_id');
            $table->index('room_id');
            $table->index('assigned_to');
        });

        DB::statement("ALTER TABLE guest_requests ADD CONSTRAINT guest_requests_type_check CHECK (type IN ('housekeeping', 'maintenance', 'complaint', 'other'))");
        DB::statement("ALTER TABLE guest_requests ADD CONSTRAINT guest_requests_source_check CHECK (source IN ('in_person', 'phone', 'message', 'concierge'))");
        DB::statement("ALTER TABLE guest_requests ADD CONSTRAINT guest_requests_status_check CHECK (status IN ('open', 'in_progress', 'resolved', 'cancelled'))");
        DB::statement('ALTER TABLE guest_requests ADD CONSTRAINT guest_requests_target_check CHECK (reservation_unit_id IS NOT NULL OR room_id IS NOT NULL)');
        DB::statement("ALTER TABLE guest_requests ADD CONSTRAINT guest_requests_resolved_check CHECK ((status = 'resolved') = (resolved_at IS NOT NULL))");
        DB::statement('ALTER TABLE guest_requests ADD CONSTRAINT guest_requests_resolved_date_check CHECK ((resolved_at IS NULL) = (resolved_business_date IS NULL))');
        DB::statement("ALTER TABLE guest_requests ADD CONSTRAINT guest_requests_cancelled_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX guest_requests_external_reference_unique ON guest_requests (property_id, external_reference) WHERE external_reference IS NOT NULL');

        app(SyncPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_requests');
    }
};
