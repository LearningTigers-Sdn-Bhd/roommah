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
        Schema::table('companies', function (Blueprint $table): void {
            $table->boolean('payment_schedule_enabled')->default(true)->after('pays_collected_taxes');
            $table->unsignedSmallInteger('agent_deposit_percent')->nullable()->after('payment_schedule_enabled');
            $table->unsignedSmallInteger('agent_deposit_hours')->nullable()->after('agent_deposit_percent');
            $table->unsignedSmallInteger('agent_full_payment_days')->nullable()->after('agent_deposit_hours');
        });

        DB::statement('ALTER TABLE companies ADD CONSTRAINT companies_payment_terms_days_check CHECK (payment_terms_days IS NULL OR payment_terms_days BETWEEN 0 AND 3650)');
        DB::statement('ALTER TABLE companies ADD CONSTRAINT companies_agent_terms_check CHECK (
            (agent_deposit_percent IS NULL OR agent_deposit_percent BETWEEN 1 AND 100)
            AND (agent_deposit_hours IS NULL OR agent_deposit_hours BETWEEN 1 AND 8760)
            AND (agent_full_payment_days IS NULL OR agent_full_payment_days BETWEEN 1 AND 365)
        )');

        // The portal is on while the company has an open portal link, so a separate switch would be a second truth.
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('portal_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->boolean('portal_enabled')->default(false)->after('pays_collected_taxes');
        });

        DB::statement('ALTER TABLE companies DROP CONSTRAINT IF EXISTS companies_agent_terms_check');
        DB::statement('ALTER TABLE companies DROP CONSTRAINT IF EXISTS companies_payment_terms_days_check');

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['payment_schedule_enabled', 'agent_deposit_percent', 'agent_deposit_hours', 'agent_full_payment_days']);
        });
    }
};
