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
        Schema::create('business_dates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->date('date');
            $table->string('status', 20)->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['property_id', 'date']);
            $table->index(['property_id', 'status']);
        });

        DB::statement("ALTER TABLE business_dates ADD CONSTRAINT business_dates_status_check CHECK (status IN ('open', 'auditing', 'closed'))");
        DB::statement("CREATE UNIQUE INDEX business_dates_one_current_per_property ON business_dates (property_id) WHERE status IN ('open', 'auditing')");
    }

    public function down(): void
    {
        Schema::dropIfExists('business_dates');
    }
};
