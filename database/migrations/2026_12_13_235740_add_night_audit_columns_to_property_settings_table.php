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
        Schema::table('property_settings', function (Blueprint $table): void {
            $table->time('audit_time')->default('02:00');
            $table->boolean('auto_audit_enabled')->default(false);
            $table->string('missed_arrival_policy')->default('keep_as_late_arrival');
            $table->string('overdue_departure_policy')->default('block');
        });

        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_missed_arrival_policy_check CHECK (missed_arrival_policy IN ('mark_no_show', 'keep_as_late_arrival'))");
        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_overdue_departure_policy_check CHECK (overdue_departure_policy IN ('extend_one_night', 'block'))");
        DB::statement('CREATE INDEX property_settings_auto_audit ON property_settings (property_id) WHERE auto_audit_enabled');
    }

    public function down(): void
    {
        Schema::table('property_settings', function (Blueprint $table): void {
            $table->dropColumn(['audit_time', 'auto_audit_enabled', 'missed_arrival_policy', 'overdue_departure_policy']);
        });
    }
};
