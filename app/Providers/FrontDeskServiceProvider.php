<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\FrontDesk\Contracts\CompanyCreditCheck;
use App\Services\FrontDesk\Contracts\RegistrationCardRequirement;
use App\Services\FrontDesk\NullCompanyCreditCheck;
use App\Services\FrontDesk\NullRegistrationCardRequirement;
use Illuminate\Support\ServiceProvider;

final class FrontDeskServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RegistrationCardRequirement::class, NullRegistrationCardRequirement::class);
        $this->app->bind(CompanyCreditCheck::class, NullCompanyCreditCheck::class);
    }
}
