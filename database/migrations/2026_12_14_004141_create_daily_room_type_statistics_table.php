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
        Schema::create('daily_room_type_statistics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->date('business_date');
            $table->unsignedBigInteger('room_type_id');
            $table->unsignedInteger('available');
            $table->unsignedInteger('sold');
            $table->timestamps();
            $table->unique(['property_id', 'business_date', 'room_type_id'], 'daily_room_type_statistics_scope_unique');
            $table->index('room_type_id');
            $table->foreign(['property_id', 'business_date'])->references(['property_id', 'date'])->on('business_dates')->restrictOnDelete();
            $table->foreign(['room_type_id', 'property_id'])->references(['id', 'property_id'])->on('room_types')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE daily_room_type_statistics ADD CONSTRAINT daily_room_type_statistics_counts_check CHECK (available >= 0 AND sold >= 0)');
        DB::statement('CREATE TRIGGER daily_room_type_statistics_write_guard BEFORE INSERT OR UPDATE OR DELETE ON daily_room_type_statistics FOR EACH ROW EXECUTE FUNCTION guard_daily_audit_snapshot()');
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_room_type_statistics');
    }
};
