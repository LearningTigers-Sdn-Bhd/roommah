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
        Schema::create('onboarding_skips', function (Blueprint $table): void {
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('step');
            $table->foreignId('skipped_by')->nullable()->constrained('users')->nullOnDelete()->index();
            $table->timestampTz('skipped_at');
            $table->primary(['property_id', 'step']);
        });

        DB::statement("ALTER TABLE onboarding_skips ADD CONSTRAINT onboarding_skips_step_check CHECK (step IN ('team', 'taxes', 'charge-items', 'discounts'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_skips');
    }
};
