<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_voucher_entries', function (Blueprint $table): void {
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('payout_voucher_id');
            $table->foreignId('commission_entry_id')->primary();
            $table->index(['property_id', 'payout_voucher_id']);
            $table->foreign(['payout_voucher_id', 'property_id'])->references(['id', 'property_id'])->on('payout_vouchers')->restrictOnDelete();
            $table->foreign(['commission_entry_id', 'property_id'])->references(['id', 'property_id'])->on('commission_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_voucher_entries');
    }
};
