<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\EInvoice\SubmitMonthlySummary;
use App\Features\EInvoicing;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Laravel\Pennant\Feature;
use Throwable;

/** Sends last month's general public summary for each property that asked for it. */
final class EInvoiceMonthlySummaryCommand extends Command
{
    protected $signature = 'einvoice:monthly-summary';

    protected $description = 'Send last month\'s general public e-invoice summary';

    public function handle(SubmitMonthlySummary $summarise): int
    {
        $month = CarbonImmutable::now('Asia/Kuala_Lumpur')->subMonthNoOverflow()->startOfMonth();

        foreach (PropertyEInvoiceSetting::query()->where('enabled', true)->where('consolidation_enabled', true)->with('property')->lazyById() as $settings) {
            if (! Feature::for($settings->property)->active(EInvoicing::class)) {
                continue;
            }

            try {
                $summarise(null, $settings->property, $month);
            } catch (Throwable $exception) {
                // One property's gap does not stop the others.
                Log::warning('E-invoice monthly summary failed', ['property_id' => $settings->property_id, 'reason' => $exception::class]);
            }
        }

        return self::SUCCESS;
    }
}
