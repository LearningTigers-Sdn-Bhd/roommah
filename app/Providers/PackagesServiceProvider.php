<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Packages\PackageOptions;
use App\Services\Packages\PackageStayExtraSync;
use App\Services\Reservations\Contracts\PackageStayLookup;
use Illuminate\Support\ServiceProvider;

final class PackagesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PackageStayLookup::class, PackageOptions::class);
        $this->app->tag([PackageStayExtraSync::class], 'stay-extras');
    }
}
