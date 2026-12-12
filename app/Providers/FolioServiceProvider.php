<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Folio\FolioInvoiceIssue;
use App\Models\Property\PrintSetting;
use App\Services\Folio\Contracts\FolioLock;
use App\Services\Folio\NullFolioLock;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

final class FolioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FolioLock::class, NullFolioLock::class);
    }

    public function boot(): void
    {
        Relation::morphMap([
            'folio_invoice_issue' => FolioInvoiceIssue::class,
            'print_setting' => PrintSetting::class,
        ]);
    }
}
