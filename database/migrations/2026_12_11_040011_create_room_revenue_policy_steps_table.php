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
        Schema::create('room_revenue_policy_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('room_revenue_policy_id')->constrained('room_revenue_policies')->cascadeOnDelete();
            $table->unsignedSmallInteger('days_before');
            $table->decimal('amount', 12, 2)->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->timestamps();

            $table->index('property_id');
            $table->unique(['room_revenue_policy_id', 'days_before']);
        });

        DB::statement('ALTER TABLE room_revenue_policy_steps ADD CONSTRAINT room_revenue_policy_steps_days_check CHECK (days_before BETWEEN 0 AND 365)');
        DB::statement('ALTER TABLE room_revenue_policy_steps ADD CONSTRAINT room_revenue_policy_steps_amount_check CHECK (amount IS NULL OR amount >= 0)');
        DB::statement('ALTER TABLE room_revenue_policy_steps ADD CONSTRAINT room_revenue_policy_steps_percent_check CHECK (percent IS NULL OR (percent >= 0 AND percent <= 100))');
        DB::statement('ALTER TABLE room_revenue_policy_steps ADD CONSTRAINT room_revenue_policy_steps_charge_check CHECK ((amount IS NULL) <> (percent IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_revenue_policy_steps');
    }
};
