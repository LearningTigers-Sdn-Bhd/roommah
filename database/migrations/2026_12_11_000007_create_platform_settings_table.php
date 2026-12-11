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
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('require_go_live_approval')->default(false);
            $table->string('media_disk', 20)->default('local');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE platform_settings ADD CONSTRAINT platform_settings_single_row CHECK (id = 1)');
        DB::statement("ALTER TABLE platform_settings ADD CONSTRAINT platform_settings_media_disk_check CHECK (media_disk IN ('local', 'r2'))");

        DB::table('platform_settings')->insert([
            'id' => 1,
            'require_go_live_approval' => false,
            'media_disk' => 'local',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
