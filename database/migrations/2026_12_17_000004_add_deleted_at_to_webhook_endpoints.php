<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A deleted endpoint stays as a row: its delivery tries are append-only.
        Schema::table('webhook_endpoints', fn (Blueprint $table) => $table->softDeletes());
    }

    public function down(): void
    {
        Schema::table('webhook_endpoints', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
