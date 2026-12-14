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
        Schema::create('property_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('category', 20);
            $table->decimal('amount', 12, 2);
            $table->string('recurrence', 10);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('scope', 15);
            $table->string('allocation', 15);
            $table->string('notes', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'property_costs_id_property_id_unique');
            $table->index(['property_id', 'starts_on']);
            $table->index('created_by');
        });

        DB::statement("ALTER TABLE property_costs ADD CONSTRAINT property_costs_category_check CHECK (category IN ('utilities', 'maintenance', 'cleaning', 'supplies', 'insurance', 'management', 'other'))");
        DB::statement("ALTER TABLE property_costs ADD CONSTRAINT property_costs_recurrence_check CHECK (recurrence IN ('once', 'monthly'))");
        DB::statement("ALTER TABLE property_costs ADD CONSTRAINT property_costs_scope_check CHECK (scope IN ('all_units', 'chosen_units'))");
        DB::statement("ALTER TABLE property_costs ADD CONSTRAINT property_costs_allocation_check CHECK (allocation IN ('equally', 'by_nights'))");
        DB::statement('ALTER TABLE property_costs ADD CONSTRAINT property_costs_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE property_costs ADD CONSTRAINT property_costs_name_check CHECK (name = btrim(name) AND name <> '')");
        // A cost belongs to whole months: it starts on a first day and ends on a last day.
        DB::statement("ALTER TABLE property_costs ADD CONSTRAINT property_costs_starts_on_check CHECK (starts_on = date_trunc('month', starts_on)::date)");
        DB::statement("ALTER TABLE property_costs ADD CONSTRAINT property_costs_ends_on_check CHECK (ends_on IS NULL OR (recurrence = 'monthly' AND ends_on >= starts_on AND ends_on = (date_trunc('month', ends_on) + interval '1 month - 1 day')::date))");
    }

    public function down(): void
    {
        Schema::dropIfExists('property_costs');
    }
};
