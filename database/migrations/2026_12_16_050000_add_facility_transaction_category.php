<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string EXISTING = "'room', 'food_and_beverage', 'laundry', 'minibar', 'fee', 'transport', 'tax', 'discount', 'cash', 'card', 'bank_transfer', 'e_wallet', 'ota_collected', 'direct_bill', 'deposit', 'refund', 'adjustment', 'opening_balance', 'old_system', 'online', 'other'";

    public function up(): void
    {
        $this->replaceChecks(self::EXISTING.", 'facility'");
    }

    public function down(): void
    {
        $this->replaceChecks(self::EXISTING);
    }

    private function replaceChecks(string $categories): void
    {
        DB::statement('ALTER TABLE transaction_codes DROP CONSTRAINT transaction_codes_category_check');
        DB::statement("ALTER TABLE transaction_codes ADD CONSTRAINT transaction_codes_category_check CHECK (category IN ({$categories}))");
        DB::statement('ALTER TABLE folio_routing_rules DROP CONSTRAINT folio_routing_rules_category_check');
        DB::statement("ALTER TABLE folio_routing_rules ADD CONSTRAINT folio_routing_rules_category_check CHECK (category IS NULL OR category IN ({$categories}))");
    }
};
