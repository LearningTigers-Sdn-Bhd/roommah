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
        Schema::create('unit_owner_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->unsignedBigInteger('unit_owner_id')->unique();
            $table->string('bank_name', 100);
            $table->string('account_name', 120);
            // Ciphertext from the encrypted cast. The plain number is never stored.
            $table->text('account_number');
            $table->string('swift_code', 11)->nullable();
            $table->timestamps();

            $table->index('property_id');
        });

        DB::statement('ALTER TABLE unit_owner_bank_accounts ADD CONSTRAINT unit_owner_bank_accounts_owner_foreign FOREIGN KEY (unit_owner_id, property_id) REFERENCES unit_owners (id, property_id) ON DELETE RESTRICT');
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_owner_bank_accounts');
    }
};
