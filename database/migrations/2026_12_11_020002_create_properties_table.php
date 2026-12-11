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
        Schema::create('properties', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name');
            $table->string('type')->nullable()->index();
            $table->string('status')->default('onboarding')->index();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('state_code')->nullable();
            $table->string('postal_code')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('legal_name')->nullable();
            $table->string('registration_number')->nullable();
            $table->string('tin')->nullable();
            $table->text('about')->nullable();
            $table->timestamp('onboarding_started_at')->nullable();
            $table->timestamp('went_live_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_from_status')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_code_check CHECK (code ~ '^[A-Z]{2}[0-9]{4,}$')");
        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_type_check CHECK (type IS NULL OR type IN ('hotel', 'hostel', 'resort', 'serviced_apartment', 'homestay'))");
        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_status_check CHECK (status IN ('onboarding', 'live', 'suspended'))");
        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_suspended_from_status_check CHECK (suspended_from_status IS NULL OR suspended_from_status IN ('onboarding', 'live'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
