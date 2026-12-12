<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\User;
use App\Services\Folio\Contracts\FolioLock;
use Illuminate\Support\Facades\DB;

/**
 * Reopens a Closed folio unless a downstream FolioLock (such as E-Invoicing) blocks it.
 * Preserves all prior FolioInvoiceIssue history rows; closing again will issue a fresh number.
 */
final class ReopenFolio
{
    public function __construct(private FolioLock $folioLock) {}

    public function __invoke(User $actor, Folio $folio): FolioStatusResult
    {
        return DB::transaction(function () use ($actor, $folio): FolioStatusResult {
            $locked = Folio::query()
                ->where('property_id', $folio->property_id)
                ->whereKey($folio->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== FolioStatus::Closed) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_NOT_CLOSED);
            }

            $lockReason = $this->folioLock->lockReason($locked);

            if ($lockReason !== null) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_FOLIO_LOCKED, $lockReason);
            }

            $previousInvoiceNumber = $locked->invoice_number;
            $locked->status = FolioStatus::Open;
            $locked->invoice_number = null;
            $locked->closed_at = null;
            $locked->closed_by = null;
            $locked->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('folio.reopened')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'folio_id' => $locked->id,
                    'previous_invoice_number' => $previousInvoiceNumber,
                ])
                ->log('Folio reopened');

            return FolioStatusResult::ok($locked);
        });
    }
}
