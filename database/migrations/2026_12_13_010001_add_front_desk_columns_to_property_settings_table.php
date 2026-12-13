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
            $table->decimal('security_deposit_amount', 12, 2)->default('0.00')->after('auto_assign_rooms');
            $table->boolean('auto_clean_on_check_out')->default(false)->after('security_deposit_amount');
        });

        DB::statement('ALTER TABLE property_settings ADD CONSTRAINT property_settings_security_deposit_amount_check CHECK (security_deposit_amount >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT IF EXISTS property_settings_security_deposit_amount_check');

        Schema::table('property_settings', function (Blueprint $table): void {
            $table->dropColumn(['security_deposit_amount', 'auto_clean_on_check_out']);
        });
    }
};
