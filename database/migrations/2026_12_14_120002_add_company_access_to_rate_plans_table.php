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
        Schema::table('rate_plans', function (Blueprint $table): void {
            $table->string('company_access', 20)->default('everyone')->after('bookable_online');
            $table->boolean('company_at_desk')->default(true)->after('company_access');
            $table->boolean('company_in_portal')->default(false)->after('company_at_desk');
            $table->string('company_market', 20)->default('all')->after('company_in_portal');

            $table->index(['property_id', 'company_access']);
        });

        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_company_access_check CHECK (company_access IN ('everyone', 'all', 'selected'))");
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_company_market_check CHECK (company_market IN ('all', 'local', 'international'))");
        // Only these companies is a derived plan setting; a base plan may still limit its market to companies.
        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_company_all_check CHECK (company_access <> \'all\' OR company_at_desk OR company_in_portal)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT IF EXISTS rate_plans_company_all_check');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT IF EXISTS rate_plans_company_market_check');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT IF EXISTS rate_plans_company_access_check');

        Schema::table('rate_plans', function (Blueprint $table): void {
            $table->dropIndex(['property_id', 'company_access']);
            $table->dropColumn(['company_access', 'company_at_desk', 'company_in_portal', 'company_market']);
        });
    }
};
