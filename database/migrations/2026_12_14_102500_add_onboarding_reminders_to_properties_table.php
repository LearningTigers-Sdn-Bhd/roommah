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
        Schema::table('properties', function (Blueprint $table): void {
            $table->timestamp('onboarding_last_activity_at')->nullable();
            $table->smallInteger('onboarding_reminder_stage')->default(0);
        });

        DB::statement('ALTER TABLE properties ADD CONSTRAINT properties_onboarding_reminder_stage_check CHECK (onboarding_reminder_stage BETWEEN 0 AND 2)');
        DB::statement("CREATE INDEX properties_due_onboarding_reminders_idx ON properties (coalesce(onboarding_last_activity_at, onboarding_started_at, created_at), id) WHERE status = 'onboarding' AND onboarding_reminder_stage < 2");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX properties_due_onboarding_reminders_idx');

        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn(['onboarding_last_activity_at', 'onboarding_reminder_stage']);
        });
    }
};
