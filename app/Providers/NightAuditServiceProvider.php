<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\NightAudit\AuditSnapshot;
use App\Actions\NightAudit\SnapshotStatistics;
use App\Services\FrontDesk\Performance\AuditedDailyStatsProvider;
use App\Services\NightAudit\StoredAuditedDailyStatsProvider;
use Illuminate\Support\ServiceProvider;

final class NightAuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AuditSnapshot::class, SnapshotStatistics::class);
        $this->app->bind(AuditedDailyStatsProvider::class, StoredAuditedDailyStatsProvider::class);
    }
}
