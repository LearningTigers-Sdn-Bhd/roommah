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
        Schema::create('charge_item_child_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('charge_item_id')->constrained('charge_items')->cascadeOnDelete();
            $table->foreignId('property_age_group_id')->constrained('property_age_groups')->cascadeOnDelete();
            $table->string('pricing', 10);
            $table->decimal('value', 12, 2)->nullable();
            $table->timestamps();

            $table->unique(['charge_item_id', 'property_age_group_id']);
            $table->index('property_age_group_id');
        });

        DB::statement("ALTER TABLE charge_item_child_prices ADD CONSTRAINT charge_item_child_prices_pricing_check CHECK (
            (pricing = 'free' AND value IS NULL)
            OR (pricing = 'percent' AND value > 0 AND value <= 100)
            OR (pricing = 'fixed' AND value >= 0)
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_item_child_prices');
    }
};
