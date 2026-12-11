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
        Schema::create('room_statuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->unique()->constrained('rooms')->cascadeOnDelete();
            $table->string('status', 10)->default('clean');
            $table->foreignId('last_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_changed_at')->nullable();
            $table->timestamps();

            $table->index('last_changed_by');
        });

        DB::statement("ALTER TABLE room_statuses ADD CONSTRAINT room_statuses_status_check CHECK (status IN ('clean', 'dirty', 'inspected'))");

        // Every room that exists before housekeeping starts gets its Clean row now.
        DB::statement(<<<'SQL'
            INSERT INTO room_statuses (room_id, status, created_at, updated_at)
            SELECT id, 'clean', now(), now() FROM rooms
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('room_statuses');
    }
};
