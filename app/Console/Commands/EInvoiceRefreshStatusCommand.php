<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\EInvoice\RefreshEInvoiceStatus;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Features\EInvoicing;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Laravel\Pennant\Feature;
use Throwable;

final class EInvoiceRefreshStatusCommand extends Command
{
    protected $signature = 'einvoice:refresh-status';

    protected $description = 'Check LHDN for e-invoices still waiting for an answer';

    public function handle(RefreshEInvoiceStatus $refresh): int
    {
        $waiting = [EInvoiceStatus::Pending->value, EInvoiceStatus::Submitted->value];

        foreach (PropertyEInvoiceSetting::query()->where('enabled', true)->with('property')->lazyById() as $settings) {
            if (! Feature::for($settings->property)->active(EInvoicing::class)) {
                continue;
            }

            EInvoiceSubmission::query()->where('property_id', $settings->property_id)->whereIn('status', $waiting)
                ->orderBy('id')->each(function (EInvoiceSubmission $record) use ($refresh, $settings): void {
                    try {
                        $refresh($settings, $record);
                    } catch (Throwable $exception) {
                        // Logged without the submission's document or the settings' secrets.
                        Log::warning('E-invoice status check failed', ['submission_id' => $record->id, 'reason' => $exception::class]);
                    }
                });
        }

        return self::SUCCESS;
    }
}
