<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\FrontDesk\Contracts\CompanyCreditCheck;
use App\Services\FrontDesk\Contracts\RegistrationCardRequirement;
use App\Services\FrontDesk\NullCompanyCreditCheck;
use App\Services\FrontDesk\Performance\AuditedDailyStatsProvider;
use App\Services\FrontDesk\Performance\NullAuditedDailyStatsProvider;
use App\Services\Registration\PropertyRegistrationCardRequirement;
use Illuminate\Support\ServiceProvider;

final class FrontDeskServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RegistrationCardRequirement::class, PropertyRegistrationCardRequirement::class);
        $this->app->bind(CompanyCreditCheck::class, NullCompanyCreditCheck::class);
        $this->app->bind(AuditedDailyStatsProvider::class, NullAuditedDailyStatsProvider::class);
    }
}
