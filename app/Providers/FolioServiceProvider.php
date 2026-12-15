<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Folio\FolioInvoiceIssue;
use App\Models\Property\PrintSetting;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

final class FolioServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::morphMap([
            'folio_invoice_issue' => FolioInvoiceIssue::class,
            'print_setting' => PrintSetting::class,
        ]);
    }
}
