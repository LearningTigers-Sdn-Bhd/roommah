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
        Schema::create('guest_identity_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('guest_id')->constrained('guests')->cascadeOnDelete();
            $table->string('type', 10);
            $table->text('number');
            $table->char('number_hmac', 64);
            $table->char('issuing_country_code', 2)->nullable();
            $table->date('expires_on')->nullable();
            $table->timestamps();

            $table->index('guest_id');
            $table->index(['property_id', 'number_hmac']);
        });

        DB::statement("ALTER TABLE guest_identity_documents ADD CONSTRAINT guest_identity_documents_type_check CHECK (type IN ('mykad', 'passport', 'other'))");
        DB::statement("ALTER TABLE guest_identity_documents ADD CONSTRAINT guest_identity_documents_country_check CHECK (issuing_country_code IS NULL OR issuing_country_code ~ '^[A-Z]{2}$')");
        DB::statement("ALTER TABLE guest_identity_documents ADD CONSTRAINT guest_identity_documents_hmac_check CHECK (number_hmac ~ '^[0-9a-f]{64}$')");

        Schema::table('property_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id_document_retention_days')->nullable()->after('allow_support_access');
        });

        DB::statement('ALTER TABLE property_settings ADD CONSTRAINT property_settings_id_retention_check CHECK (id_document_retention_days IS NULL OR id_document_retention_days >= 1)');

        app(SyncPermissions::class)();
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT IF EXISTS property_settings_id_retention_check');

        Schema::table('property_settings', function (Blueprint $table): void {
            $table->dropColumn('id_document_retention_days');
        });

        Schema::dropIfExists('guest_identity_documents');
    }
};
