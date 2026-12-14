<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ARI outbox: one line per date range of a room type (and rate plan) that must be sent again. Values are never
     * stored; the flush calculates them when it sends. `sent_at` null means waiting.
     */
    public function up(): void
    {
        Schema::create('channel_ari_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_plan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->date('date_from');
            $table->date('date_to');
            $table->timestamp('sent_at')->nullable();
            $table->string('task_id', 40)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['channel_property_id', 'sent_at']);
            $table->index(['channel_property_id', 'room_type_id', 'rate_plan_id', 'kind'], 'channel_ari_changes_waiting_index');
        });

        DB::statement("ALTER TABLE channel_ari_changes ADD CONSTRAINT channel_ari_changes_kind_check CHECK (kind IN ('availability', 'rates', 'restrictions'))");
        DB::statement('ALTER TABLE channel_ari_changes ADD CONSTRAINT channel_ari_changes_range_check CHECK (date_to >= date_from)');
        DB::statement('ALTER TABLE channel_ari_changes ADD CONSTRAINT channel_ari_changes_kind_plan_check CHECK ((kind = \'availability\') = (rate_plan_id IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_ari_changes');
    }
};
