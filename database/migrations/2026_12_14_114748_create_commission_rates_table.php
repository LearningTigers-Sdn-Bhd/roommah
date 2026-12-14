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
        Schema::create('commission_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('service', 30);
            $table->decimal('rate', 5, 2);
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['service', 'effective_from']);
        });

        DB::statement("ALTER TABLE commission_rates ADD CHECK (service IN ('booking_engine', 'channel_manager')), ADD CHECK (rate BETWEEN 0 AND 100)");

        $now = now();
        DB::table('commission_rates')->insert([
            ['service' => 'booking_engine', 'rate' => '10.00', 'effective_from' => '2026-01-01', 'created_at' => $now, 'updated_at' => $now],
            ['service' => 'channel_manager', 'rate' => '3.00', 'effective_from' => '2026-01-01', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_rates');
    }
};
