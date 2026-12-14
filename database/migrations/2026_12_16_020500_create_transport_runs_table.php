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
        Schema::create('transport_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('mode', 10);
            $table->date('date');
            $table->string('kind', 10);
            $table->string('direction', 3)->nullable();
            $table->foreignId('transport_departure_id')->nullable();
            $table->time('leaves_at', 0)->nullable();
            $table->time('arrives_at', 0)->nullable();
            $table->string('pickup_point')->nullable();
            $table->foreignId('vehicle_id')->nullable();
            $table->string('job_type', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'property_id']);
            $table->index(['property_id', 'mode', 'date']);
            $table->index(['transport_departure_id', 'property_id', 'date', 'id'], 'transport_runs_departure_property_date_index');
            $table->index('vehicle_id');
            $table->index('cancelled_by');
            $table->index('done_by');

            $table->foreign(['transport_departure_id', 'property_id'], 'transport_runs_departure_foreign')->references(['id', 'property_id'])->on('transport_departures')->restrictOnDelete();
            $table->foreign(['vehicle_id', 'property_id'], 'transport_runs_vehicle_foreign')->references(['id', 'property_id'])->on('transport_vehicles')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_mode_check CHECK (mode IN ('boat', 'road'))");
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_kind_check CHECK (kind IN ('guests', 'job'))");
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_direction_check CHECK (direction IS NULL OR direction IN ('in', 'out'))");
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_job_type_check CHECK (job_type IS NULL OR job_type IN ('diesel', 'linen', 'supplies', 'staff', 'maintenance', 'other'))");
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_shape_check CHECK (
            (kind = 'guests') = (direction IS NOT NULL)
            AND (kind = 'job') = (job_type IS NOT NULL)
            AND (transport_departure_id IS NULL OR (mode = 'boat' AND kind = 'guests'))
            AND (transport_departure_id IS NOT NULL OR leaves_at IS NOT NULL)
            AND (kind = 'guests' OR arrives_at IS NULL)
            AND (done_at IS NULL OR kind = 'job')
        )");
        DB::statement('ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_time_order_check CHECK (arrives_at IS NULL OR leaves_at IS NULL OR arrives_at > leaves_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_runs');
    }
};
