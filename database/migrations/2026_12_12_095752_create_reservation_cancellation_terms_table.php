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
        Schema::create('reservation_cancellation_terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('charge_mode', 20);
            $table->string('percent_basis', 20)->nullable();
            $table->string('applies_to', 20);
            $table->text('text_en');
            $table->text('text_ms');
            $table->timestamps();

            $table->unique(['id', 'property_id'], 'cancellation_terms_id_property_unique');
            $table->foreign(['reservation_id', 'property_id'], 'cancellation_terms_reservation_property_fk')
                ->references(['id', 'property_id'])->on('reservations')->cascadeOnDelete();
        });

        DB::statement("ALTER TABLE reservation_cancellation_terms ADD CONSTRAINT cancellation_terms_mode_check CHECK (charge_mode IN ('free', 'fixed_amount', 'percentage'))");
        DB::statement("ALTER TABLE reservation_cancellation_terms ADD CONSTRAINT cancellation_terms_basis_check CHECK ((percent_basis IS NOT NULL) = (charge_mode = 'percentage') AND (percent_basis IS NULL OR percent_basis IN ('booked_rate', 'current_rate')))");
        DB::statement("ALTER TABLE reservation_cancellation_terms ADD CONSTRAINT cancellation_terms_scope_check CHECK (applies_to IN ('first_night', 'whole_stay', 'unused_nights', 'one_charge'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_cancellation_terms');
    }
};
