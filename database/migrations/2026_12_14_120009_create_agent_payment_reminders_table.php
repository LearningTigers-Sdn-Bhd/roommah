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
        Schema::create('agent_payment_reminders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('property_id');
            $table->string('stage', 20);
            $table->string('kind', 20);
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['reservation_id', 'stage', 'kind']);
            $table->index(['property_id', 'sent_at']);
        });

        DB::statement('ALTER TABLE agent_payment_reminders ADD CONSTRAINT agent_payment_reminders_reservation_foreign FOREIGN KEY (reservation_id, property_id) REFERENCES reservations (id, property_id) ON DELETE CASCADE');
        DB::statement("ALTER TABLE agent_payment_reminders ADD CONSTRAINT agent_payment_reminders_stage_check CHECK (stage IN ('all', 'deposit', 'balance', 'full'))");
        DB::statement("ALTER TABLE agent_payment_reminders ADD CONSTRAINT agent_payment_reminders_kind_check CHECK (kind IN ('schedule', 'reminder', 'overdue'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_payment_reminders');
    }
};
