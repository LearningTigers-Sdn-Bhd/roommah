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
        Schema::create('go_live_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at');
            $table->string('decision')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('decided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->date('opening_date')->nullable();
            $table->timestamps();
        });

        Schema::create('go_live_review_flags', function (Blueprint $table): void {
            $table->foreignId('go_live_review_id')->constrained()->cascadeOnDelete();
            $table->string('step');
            $table->primary(['go_live_review_id', 'step']);
        });

        DB::statement('CREATE UNIQUE INDEX go_live_reviews_pending_per_property ON go_live_reviews (property_id) WHERE decision IS NULL');
        DB::statement("ALTER TABLE go_live_reviews ADD CONSTRAINT go_live_reviews_decision_check CHECK (
            (decision IS NULL AND decided_by IS NULL AND decided_at IS NULL AND opening_date IS NULL AND note IS NULL)
            OR (decision IS NOT NULL AND decision IN ('approved', 'rejected', 'withdrawn') AND decided_by IS NOT NULL AND decided_at IS NOT NULL
                AND (opening_date IS NOT NULL) = (decision = 'approved') AND (note IS NOT NULL) = (decision = 'rejected'))
        )");
        $this->propertyStatusChecks(true);
    }

    public function down(): void
    {
        DB::table('properties')->where('status', 'pending_approval')->update(['status' => 'onboarding']);
        DB::table('properties')->where('suspended_from_status', 'pending_approval')->update(['suspended_from_status' => 'onboarding']);
        $this->propertyStatusChecks(false);
        Schema::dropIfExists('go_live_review_flags');
        Schema::dropIfExists('go_live_reviews');
    }

    private function propertyStatusChecks(bool $includePending): void
    {
        $pending = $includePending ? ", 'pending_approval'" : '';
        DB::statement('ALTER TABLE properties DROP CONSTRAINT properties_status_check, DROP CONSTRAINT properties_suspended_from_status_check');
        DB::statement("ALTER TABLE properties
            ADD CONSTRAINT properties_status_check CHECK (status IN ('onboarding', 'live', 'suspended'$pending)),
            ADD CONSTRAINT properties_suspended_from_status_check CHECK (suspended_from_status IS NULL OR suspended_from_status IN ('onboarding', 'live'$pending))");
    }
};
