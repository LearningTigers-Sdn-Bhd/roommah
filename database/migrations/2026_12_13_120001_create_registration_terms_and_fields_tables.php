<?php

declare(strict_types=1);

use App\Actions\Registration\SeedRegistrationCardFields;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Actions\Staff\SyncPermissions;
use App\Enums\Registration\RegistrationCardField;
use App\Models\Property\Property;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_settings', function (Blueprint $table): void {
            $table->string('registration_card_scope', 20)->default('primary_only');
            $table->boolean('card_required_for_check_in')->default(false);
            $table->string('registration_card_header', 20)->default('compact');
        });

        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_registration_card_scope_check CHECK (registration_card_scope IN ('primary_only', 'every_adult'))");
        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_registration_card_header_check CHECK (registration_card_header IN ('compact', 'normal'))");

        Schema::create('terms_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('kind', 30)->default('registration_terms');
            $table->string('name', 100);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['property_id', 'kind']);
        });

        DB::statement("ALTER TABLE terms_documents ADD CONSTRAINT terms_documents_kind_check CHECK (kind IN ('registration_terms', 'confirmation_letter'))");
        DB::statement('CREATE UNIQUE INDEX terms_documents_one_default_per_kind ON terms_documents (property_id, kind) WHERE is_default');

        Schema::create('registration_card_terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('terms_document_id')->constrained('terms_documents')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->unsignedInteger('version');
            $table->text('body');
            $table->string('preset', 30)->nullable();
            $table->unsignedSmallInteger('preset_version')->nullable();
            $table->timestampTz('published_at');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();

            $table->unique(['terms_document_id', 'locale', 'version']);
            $table->index(['terms_document_id', 'locale', 'version']);
        });

        DB::statement("ALTER TABLE registration_card_terms ADD CONSTRAINT registration_card_terms_locale_check CHECK (locale IN ('en', 'ms'))");
        DB::statement('ALTER TABLE registration_card_terms ADD CONSTRAINT registration_card_terms_version_check CHECK (version >= 1)');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_registration_card_terms_update()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Published registration card terms versions are immutable';
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::statement(<<<'SQL'
            CREATE TRIGGER registration_card_terms_immutable_update
            BEFORE UPDATE ON registration_card_terms
            FOR EACH ROW
            EXECUTE FUNCTION prevent_registration_card_terms_update()
        SQL);

        Schema::create('registration_card_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('field', 40);
            $table->string('visibility', 10);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['property_id', 'field']);
            $table->index(['property_id', 'position']);
        });

        $fieldValues = implode("', '", array_column(RegistrationCardField::cases(), 'value'));
        DB::statement("ALTER TABLE registration_card_fields ADD CONSTRAINT registration_card_fields_field_check CHECK (field IN ('{$fieldValues}'))");
        DB::statement("ALTER TABLE registration_card_fields ADD CONSTRAINT registration_card_fields_visibility_check CHECK (visibility IN ('hidden', 'optional', 'required'))");

        Schema::table('room_types', function (Blueprint $table): void {
            $table->foreignId('terms_document_id')->nullable()->constrained('terms_documents')->nullOnDelete();
        });

        // Existing properties receive the new registration permissions and default configuration.
        app(SyncPermissions::class)();

        $seedFields = app(SeedRegistrationCardFields::class);
        $seedTerms = app(SeedRegistrationTerms::class);

        Property::query()->orderBy('id')->each(static function (Property $property) use ($seedFields, $seedTerms): void {
            $seedFields($property);
            $seedTerms($property);
        });
    }

    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('terms_document_id');
        });

        Schema::dropIfExists('registration_card_fields');

        DB::statement('DROP TRIGGER IF EXISTS registration_card_terms_immutable_update ON registration_card_terms');
        DB::statement('DROP FUNCTION IF EXISTS prevent_registration_card_terms_update()');

        Schema::dropIfExists('registration_card_terms');
        Schema::dropIfExists('terms_documents');

        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT IF EXISTS property_settings_registration_card_header_check');
        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT IF EXISTS property_settings_registration_card_scope_check');

        Schema::table('property_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'registration_card_scope',
                'card_required_for_check_in',
                'registration_card_header',
            ]);
        });
    }
};
