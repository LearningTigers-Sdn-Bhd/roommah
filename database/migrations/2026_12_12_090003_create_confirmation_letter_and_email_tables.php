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
        Schema::create('confirmation_letter_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('title', 40)->default('confirmation_letter');
            $table->text('default_body')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE confirmation_letter_settings ADD CONSTRAINT confirmation_letter_settings_title_check CHECK (title IN ('confirmation_letter', 'booking_confirmation', 'reservation_confirmation'))");

        Schema::create('confirmation_letter_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('block', 40);
            $table->boolean('visible')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['property_id', 'block']);
        });

        Schema::create('reservation_confirmation_letters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 10)->default('en');
            $table->text('body');
            $table->boolean('show_recipient')->default(true);
            $table->boolean('show_prices')->default(true);
            $table->boolean('show_cancellation_policy')->default(true);
            $table->boolean('show_payment_details')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['reservation_id', 'locale']);
        });

        DB::statement('ALTER TABLE reservation_confirmation_letters ADD CONSTRAINT reservation_confirmation_letters_res_prop_fk FOREIGN KEY (reservation_id, property_id) REFERENCES reservations (id, property_id) ON DELETE CASCADE');

        Schema::create('booking_summary_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('title', 40)->default('proforma_invoice');
            $table->boolean('show_bill_to_address')->default(true);
            $table->boolean('show_company_tax_numbers')->default(true);
            $table->boolean('show_cancellation_policy')->default(true);
            $table->boolean('show_payment_details')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE booking_summary_settings ADD CONSTRAINT booking_summary_settings_title_check CHECK (title IN ('proforma_invoice', 'booking_summary', 'reservation_summary'))");

        Schema::create('property_guest_emails', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('email', 60);
            $table->string('subject', 200);
            $table->text('body');
            $table->timestamps();

            $table->unique(['property_id', 'email']);
        });

        DB::statement("ALTER TABLE property_guest_emails ADD CONSTRAINT property_guest_emails_email_check CHECK (email IN ('booking_confirmation', 'booking_summary'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('property_guest_emails');
        Schema::dropIfExists('booking_summary_settings');
        Schema::dropIfExists('reservation_confirmation_letters');
        Schema::dropIfExists('confirmation_letter_blocks');
        Schema::dropIfExists('confirmation_letter_settings');
    }
};
