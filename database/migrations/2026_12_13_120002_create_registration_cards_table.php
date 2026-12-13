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
        Schema::create('registration_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_guest_id')->constrained('unit_guests')->restrictOnDelete();
            $table->string('number', 40)->nullable();
            $table->string('status', 15)->default('draft');
            $table->foreignId('identity_document_id')->nullable()->constrained('guest_identity_documents')->nullOnDelete();
            $table->foreignId('terms_id')->nullable()->constrained('registration_card_terms')->restrictOnDelete();
            $table->string('vehicle_plate', 20)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->string('signer_name', 150)->nullable();
            $table->string('signature_sha256', 64)->nullable();
            $table->string('signing_token_hash', 64)->nullable()->unique();
            $table->timestampTz('signing_token_expires_at')->nullable();
            $table->timestampTz('signing_token_sent_at')->nullable();
            $table->string('void_reason', 250)->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->jsonb('snapshot')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'status']);
            $table->index('terms_id');
        });

        DB::statement("ALTER TABLE registration_cards ADD CONSTRAINT registration_cards_status_check CHECK (status IN ('draft', 'signed', 'void'))");
        DB::statement("CREATE UNIQUE INDEX registration_cards_one_open_per_unit_guest ON registration_cards (unit_guest_id) WHERE status <> 'void'");
        DB::statement('CREATE UNIQUE INDEX registration_cards_property_number_unique ON registration_cards (property_id, number) WHERE number IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_cards');
    }
};
