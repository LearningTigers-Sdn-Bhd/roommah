<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Packages\PackageStayExtraSync;
use Illuminate\Support\ServiceProvider;

final class PackagesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([PackageStayExtraSync::class], 'stay-extras');
    }
}
