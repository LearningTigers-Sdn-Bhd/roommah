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
        Schema::create('facilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->string('booked_by', 20);
            $table->string('kind', 20);
            $table->boolean('needs_guide')->default(false);
            $table->boolean('needs_boat')->default(false);
            $table->integer('capacity');
            $table->foreignId('charge_item_id')->unique();
            $table->string('rate_basis', 20);
            $table->decimal('private_amount', 12, 2)->nullable();
            $table->integer('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['id', 'property_id']);
            $table->index(['property_id', 'kind', 'position', 'id']);
            $table->foreign(['charge_item_id', 'property_id'])->references(['id', 'property_id'])->on('charge_items')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX facilities_property_name_unique ON facilities (property_id, lower(name))');
        DB::statement('ALTER TABLE facilities ADD CONSTRAINT facilities_capacity_check CHECK (capacity > 0)');
        DB::statement('ALTER TABLE facilities ADD CONSTRAINT facilities_position_check CHECK (position >= 0)');
        DB::statement("ALTER TABLE facilities ADD CONSTRAINT facilities_booked_by_check CHECK (booked_by IN ('item', 'person'))");
        DB::statement("ALTER TABLE facilities ADD CONSTRAINT facilities_kind_check CHECK (kind IN ('activity', 'facility'))");
        DB::statement("ALTER TABLE facilities ADD CONSTRAINT facilities_rate_basis_check CHECK (rate_basis IN ('day', 'session', 'hour', 'each'))");
        DB::statement("ALTER TABLE facilities ADD CONSTRAINT facilities_private_amount_check CHECK (private_amount IS NULL OR (booked_by = 'person' AND private_amount >= 0 AND private_amount <> 'NaN'::numeric))");
    }

    public function down(): void
    {
        Schema::dropIfExists('facilities');
    }
};
