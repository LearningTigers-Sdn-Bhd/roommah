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
        Schema::create('partners', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('status')->index();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_status_check CHECK (
            (status IN ('invited', 'revoked') AND user_id IS NULL)
            OR (status IN ('active', 'suspended') AND user_id IS NOT NULL)
        )");
        Schema::table('properties', function (Blueprint $table): void {
            $table->foreignId('partner_id')->nullable()->index()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('partner_id');
        });
        Schema::dropIfExists('partners');
    }
};
