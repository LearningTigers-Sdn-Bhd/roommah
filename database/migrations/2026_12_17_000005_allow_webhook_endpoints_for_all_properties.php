<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An endpoint with no property hears every property's events (D-056). Its deliveries keep the event's property,
 * so they can no longer be tied to the endpoint's property by a composite key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_deliveries', function (Blueprint $table): void {
            $table->dropForeign(['webhook_endpoint_id', 'property_id']);
            $table->foreign('webhook_endpoint_id')->references('id')->on('webhook_endpoints')->cascadeOnDelete();
        });

        foreach (['webhook_endpoints', 'webhook_endpoint_events', 'webhook_deliveries'] as $name) {
            DB::statement("ALTER TABLE {$name} ALTER COLUMN property_id DROP NOT NULL");
        }
    }

    public function down(): void
    {
        // All-properties endpoints cannot exist without a null property. This fails while any remain.
        foreach (['webhook_endpoints', 'webhook_endpoint_events', 'webhook_deliveries'] as $name) {
            DB::statement("ALTER TABLE {$name} ALTER COLUMN property_id SET NOT NULL");
        }

        Schema::table('webhook_deliveries', function (Blueprint $table): void {
            $table->dropForeign(['webhook_endpoint_id']);
            $table->foreign(['webhook_endpoint_id', 'property_id'])->references(['id', 'property_id'])->on('webhook_endpoints')->cascadeOnDelete();
        });
    }
};
