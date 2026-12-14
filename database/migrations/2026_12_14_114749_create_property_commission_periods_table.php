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
        Schema::create('property_commission_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('service', 30);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['property_id', 'service', 'starts_on']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE property_commission_periods
                ADD CHECK (service IN ('booking_engine', 'channel_manager')),
                ADD CHECK (ends_on >= starts_on),
                ADD CONSTRAINT property_commission_periods_no_overlap EXCLUDE USING gist (
                    property_id WITH =, service WITH =, daterange(starts_on, ends_on, '[]') WITH &&
                )
            SQL);
        DB::statement('CREATE UNIQUE INDEX property_commission_periods_one_open ON property_commission_periods (property_id, service) WHERE ends_on IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('property_commission_periods');
    }
};
