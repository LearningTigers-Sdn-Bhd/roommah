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
        Schema::create('concierge_quotes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('rate_plan_id')->constrained()->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->date('arrival_date');
            $table->date('departure_date');
            $table->unsignedSmallInteger('adults');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index('property_id');
            $table->index('room_type_id');
            $table->index('rate_plan_id');
        });

        Schema::create('concierge_quote_children', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('concierge_quote_id')->constrained()->cascadeOnDelete()->index();
            $table->unsignedSmallInteger('age');
        });

        DB::statement('ALTER TABLE concierge_quotes ADD CHECK (departure_date > arrival_date AND departure_date <= arrival_date + 30 AND adults BETWEEN 1 AND 20)');
        DB::statement('ALTER TABLE concierge_quote_children ADD CHECK (age BETWEEN 0 AND 17)');
    }

    public function down(): void
    {
        Schema::dropIfExists('concierge_quote_children');
        Schema::dropIfExists('concierge_quotes');
    }
};
