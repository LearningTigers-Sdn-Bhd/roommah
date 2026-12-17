<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('last_property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->foreignId('last_property_group_id')->nullable()->constrained('property_groups')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('last_property_id');
            $table->dropConstrainedForeignId('last_property_group_id');
        });
    }
};
