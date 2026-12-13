<?php

declare(strict_types=1);

use App\Actions\Staff\SyncPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_statuses', function (Blueprint $table): void {
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_priority')->default(false);
            $table->date('do_not_disturb_on')->nullable();
            $table->boolean('needs_maintenance')->default(false);
            $table->string('remark', 500)->nullable();

            $table->index('assigned_to');
            $table->index('do_not_disturb_on');
        });

        Schema::create('room_cleanings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('housekeeper_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['property_id', 'date']);
            $table->index(['room_id', 'date']);
        });

        DB::statement('ALTER TABLE room_cleanings ADD CONSTRAINT room_cleanings_times_check CHECK (finished_at IS NULL OR finished_at >= started_at)');
        DB::statement('CREATE UNIQUE INDEX room_cleanings_one_open ON room_cleanings (room_id) WHERE finished_at IS NULL');

        app(SyncPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('room_cleanings');

        Schema::table('room_statuses', function (Blueprint $table): void {
            $table->dropIndex(['assigned_to']);
            $table->dropIndex(['do_not_disturb_on']);
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn([
                'is_priority',
                'do_not_disturb_on',
                'needs_maintenance',
                'remark',
            ]);
        });
    }
};
