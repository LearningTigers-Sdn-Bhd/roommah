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
        Schema::create('room_revenue_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('charge_mode', 20)->default('free');
            $table->decimal('amount', 12, 2)->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->string('percent_basis', 20)->nullable();
            $table->string('applies_to', 20);
            $table->boolean('own_taxes')->default(false);
            $table->text('text_en');
            $table->text('text_ms');
            $table->timestamps();

            $table->unique(['property_id', 'code']);
        });

        DB::statement("ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_code_check CHECK (code IN ('no_show_revenue', 'cancellation_revenue', 'early_departure_revenue', 'late_checkout_revenue'))");
        DB::statement("ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_charge_mode_check CHECK (charge_mode IN ('free', 'fixed_amount', 'percentage'))");
        DB::statement("ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_percent_basis_check CHECK (percent_basis IS NULL OR percent_basis IN ('booked_rate', 'current_rate'))");
        DB::statement("ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_applies_to_check CHECK (applies_to IN ('first_night', 'whole_stay', 'unused_nights', 'one_charge'))");
        DB::statement('ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_amount_check CHECK (amount IS NULL OR amount >= 0)');
        DB::statement('ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_percent_check CHECK (percent IS NULL OR (percent >= 0 AND percent <= 100))');
        DB::statement("ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_mode_fields_check CHECK ((charge_mode = 'free' AND amount IS NULL AND percent IS NULL AND percent_basis IS NULL) OR (charge_mode = 'fixed_amount' AND percent IS NULL AND percent_basis IS NULL AND ((code = 'cancellation_revenue' AND amount IS NULL) OR (code <> 'cancellation_revenue' AND amount IS NOT NULL))) OR (charge_mode = 'percentage' AND amount IS NULL AND percent_basis IS NOT NULL AND ((code = 'cancellation_revenue' AND percent IS NULL) OR (code <> 'cancellation_revenue' AND percent IS NOT NULL))))");
        DB::statement("ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_text_check CHECK (text_en = btrim(text_en) AND text_en <> '' AND text_ms = btrim(text_ms) AND text_ms <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('room_revenue_policies');
    }
};
