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
        Schema::create('daily_revenue', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->date('business_date');
            $table->unsignedBigInteger('transaction_code_id');
            $table->decimal('amount', 12, 2);
            $table->unsignedInteger('line_count');
            $table->timestamps();
            $table->unique(['property_id', 'business_date', 'transaction_code_id']);
            $table->index('transaction_code_id');
            $table->foreign(['property_id', 'business_date'])->references(['property_id', 'date'])->on('business_dates')->restrictOnDelete();
            $table->foreign(['transaction_code_id', 'property_id'])->references(['id', 'property_id'])->on('transaction_codes')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE daily_revenue ADD CONSTRAINT daily_revenue_count_check CHECK (line_count > 0)');
        DB::statement('CREATE TRIGGER daily_revenue_write_guard BEFORE INSERT OR UPDATE OR DELETE ON daily_revenue FOR EACH ROW EXECUTE FUNCTION guard_daily_audit_snapshot()');
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_revenue');
    }
};
