<?php

declare(strict_types=1);

use App\Enums\Webhooks\WebhookDeliveryStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('webhook_endpoint_id');
            $table->string('event', 60);
            $table->string('event_id', 60);
            $table->jsonb('payload');
            $table->boolean('is_test')->default(false);
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('error', 200)->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['webhook_endpoint_id', 'event_id']);
            $table->index(['status', 'next_attempt_at']);
            $table->foreign(['webhook_endpoint_id', 'property_id'])->references(['id', 'property_id'])->on('webhook_endpoints')->cascadeOnDelete();
        });

        $statuses = implode(', ', array_map(fn (WebhookDeliveryStatus $status): string => "'".$status->value."'", WebhookDeliveryStatus::cases()));
        DB::statement("ALTER TABLE webhook_deliveries ADD CHECK (status IN ({$statuses})), ADD CHECK (attempts <= 5)");
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
