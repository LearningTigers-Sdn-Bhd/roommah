<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE onboarding_skips
            DROP CONSTRAINT onboarding_skips_step_check,
            ADD CONSTRAINT onboarding_skips_step_check CHECK (step IN ('team', 'taxes', 'companies', 'charge-items', 'discounts'))");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE onboarding_skips
            DROP CONSTRAINT onboarding_skips_step_check,
            ADD CONSTRAINT onboarding_skips_step_check CHECK (step IN ('team', 'taxes', 'charge-items', 'discounts')) NOT VALID");
    }
};
