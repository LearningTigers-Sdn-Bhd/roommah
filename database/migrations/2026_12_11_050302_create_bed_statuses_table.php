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
        Schema::create('bed_statuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bed_id')->unique()->constrained('beds')->cascadeOnDelete();
            $table->string('status', 10)->default('clean');
            $table->foreignId('last_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_changed_at')->nullable();
            $table->timestamps();

            $table->index('last_changed_by');
        });

        DB::statement("ALTER TABLE bed_statuses ADD CONSTRAINT bed_statuses_status_check CHECK (status IN ('clean', 'dirty', 'inspected'))");

        DB::statement(<<<'SQL'
            INSERT INTO bed_statuses (bed_id, status, created_at, updated_at)
            SELECT id, 'clean', now(), now() FROM beds
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('bed_statuses');
    }
};
