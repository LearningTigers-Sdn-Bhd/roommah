<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_statuses', function (Blueprint $table): void {
            $table->string('priority_note', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('room_statuses', function (Blueprint $table): void {
            $table->dropColumn('priority_note');
        });
    }
};
