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
        Schema::create('mail_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notification_type')->nullable();
            $table->text('recipient');
            $table->char('recipient_hmac', 64);
            $table->unsignedInteger('recipient_count')->default(1);
            $table->string('subject');
            $table->string('status');
            $table->string('provider_message_id')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index('property_id');
            $table->index('actor_user_id');
            $table->index('status');
            $table->index('sent_at');
            $table->index('recipient_hmac');
            $table->index('provider_message_id');
        });

        DB::statement("ALTER TABLE mail_events ADD CONSTRAINT mail_events_status_check CHECK (status IN ('sent', 'delivered', 'bounced', 'complained', 'failed', 'suppressed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_events');
    }
};
