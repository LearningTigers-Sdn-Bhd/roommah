<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('folio_lines', function (Blueprint $table): void {
            $table->string('notes', 500)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('folio_lines', function (Blueprint $table): void {
            $table->string('notes', 255)->nullable()->change();
        });
    }
};
