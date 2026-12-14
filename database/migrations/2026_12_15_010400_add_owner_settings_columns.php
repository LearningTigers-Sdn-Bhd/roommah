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
            $table->boolean('unit_owner_show_amounts')->default(false);
            $table->string('owner_revenue_base', 12)->default('before_ota');
            $table->decimal('owner_default_share_percent', 5, 2)->default(70);
        });

        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_owner_revenue_base_check CHECK (owner_revenue_base IN ('before_ota', 'after_ota'))");
        DB::statement('ALTER TABLE property_settings ADD CONSTRAINT property_settings_owner_default_share_check CHECK (owner_default_share_percent >= 0 AND owner_default_share_percent <= 100)');

        Schema::table('booking_sources', function (Blueprint $table): void {
            $table->decimal('ota_commission_percent', 5, 2)->default(0);
        });

        DB::statement('ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_ota_commission_range_check CHECK (ota_commission_percent >= 0 AND ota_commission_percent <= 100)');
        DB::statement("ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_ota_commission_type_check CHECK (type = 'ota' OR ota_commission_percent = 0)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE booking_sources DROP CONSTRAINT IF EXISTS booking_sources_ota_commission_type_check');
        DB::statement('ALTER TABLE booking_sources DROP CONSTRAINT IF EXISTS booking_sources_ota_commission_range_check');
        Schema::table('booking_sources', function (Blueprint $table): void {
            $table->dropColumn('ota_commission_percent');
        });

        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT IF EXISTS property_settings_owner_default_share_check');
        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT IF EXISTS property_settings_owner_revenue_base_check');
        Schema::table('property_settings', function (Blueprint $table): void {
            $table->dropColumn(['unit_owner_show_amounts', 'owner_revenue_base', 'owner_default_share_percent']);
        });
    }
};
