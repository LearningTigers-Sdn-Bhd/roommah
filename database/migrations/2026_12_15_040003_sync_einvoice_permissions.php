<?php

declare(strict_types=1);

use App\Actions\Staff\SyncPermissions;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SyncPermissions::class)();
    }

    public function down(): void
    {
        // Permissions are additive and remain registered once synced.
    }
};
