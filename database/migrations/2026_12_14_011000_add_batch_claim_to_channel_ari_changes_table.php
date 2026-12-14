<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Claim token and timestamp so concurrent writers never merge into an in-flight batch and an older batch never
     * marks newer changes as sent.
     */
    public function up(): void
    {
        Schema::table('channel_ari_changes', function (Blueprint $table): void {
            $table->string('batch_token', 36)->nullable()->after('last_error');
            $table->timestamp('claimed_at')->nullable()->after('batch_token');

            $table->index(['channel_property_id', 'batch_token']);
        });
    }

    public function down(): void
    {
        Schema::table('channel_ari_changes', function (Blueprint $table): void {
            $table->dropIndex(['channel_property_id', 'batch_token']);
            $table->dropColumn(['batch_token', 'claimed_at']);
        });
    }
};
