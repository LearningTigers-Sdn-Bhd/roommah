<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's pages an API only guest may return to after Curlec's checkout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_return_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->timestamps();

            $table->unique(['property_id', 'url']);
        });

        DB::statement("ALTER TABLE booking_return_addresses ADD CONSTRAINT booking_return_addresses_https_check CHECK (url LIKE 'https://%')");
        DB::statement("ALTER TABLE booking_return_addresses ADD CONSTRAINT booking_return_addresses_fragment_check CHECK (position('#' in url) = 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_return_addresses');
    }
};
