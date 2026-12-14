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
        Schema::create('payout_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('number', 40)->unique();
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_on');
            $table->decimal('amount', 12, 2);
            $table->string('status', 20);
            $table->jsonb('snapshot')->nullable();
            $table->foreignId('approved_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('paid_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->date('paid_on')->nullable();
            $table->string('paid_reference')->nullable();
            $table->timestamps();
            $table->unique(['property_id', 'period_end']);
            $table->unique(['id', 'property_id']);
            $table->index(['property_id', 'status', 'due_on']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payout_vouchers
                ADD CHECK (status IN ('draft', 'approved', 'paid', 'carried_forward')),
                ADD CHECK (period_start <= period_end AND period_end < due_on),
                ADD CHECK ((status IN ('approved', 'paid')) = (approved_by IS NOT NULL AND approved_at IS NOT NULL AND snapshot IS NOT NULL)),
                ADD CHECK ((status = 'paid') = (paid_by IS NOT NULL AND paid_on IS NOT NULL AND paid_reference IS NOT NULL))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_vouchers');
    }
};
