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
        Schema::create('property_e_invoice_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('environment', 20)->default('offline');
            $table->boolean('consolidation_enabled')->default(false);
            $table->timestamp('live_confirmed_at')->nullable();
            $table->string('client_id')->nullable();
            $table->text('client_secret')->nullable();
            $table->text('certificate')->nullable();
            $table->text('private_key')->nullable();
            $table->string('supplier_name')->nullable();
            $table->string('supplier_tin', 20)->nullable();
            $table->string('supplier_brn', 20)->nullable();
            $table->string('supplier_msic', 5)->nullable();
            $table->string('supplier_email')->nullable();
            $table->string('supplier_phone', 20)->nullable();
            $table->string('supplier_address_line1')->nullable();
            $table->string('supplier_city')->nullable();
            $table->string('supplier_postcode', 5)->nullable();
            $table->string('supplier_state_code', 2)->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE property_e_invoice_settings ADD CHECK (environment IN ('offline', 'sandbox', 'production'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('property_e_invoice_settings');
    }
};
