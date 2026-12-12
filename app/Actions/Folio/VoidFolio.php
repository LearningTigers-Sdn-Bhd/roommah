<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Voids an empty Open folio. Folios with posted ledger lines cannot be voided.
 */
final class VoidFolio
{
    public function __invoke(User $actor, Folio $folio): FolioStatusResult
    {
        return DB::transaction(function () use ($actor, $folio): FolioStatusResult {
            $locked = Folio::query()
                ->where('property_id', $folio->property_id)
                ->whereKey($folio->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== FolioStatus::Open) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_NOT_OPEN);
            }

            $hasLines = FolioLine::query()
                ->where('property_id', $locked->property_id)
                ->where('folio_id', $locked->id)
                ->exists();

            if ($hasLines) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_FOLIO_HAS_LINES);
            }

            if (FolioRoutingRule::query()->where('reservation_id', $locked->reservation_id)->where('target_folio_id', $locked->id)->exists()) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_RECEIVES_SCHEDULED);
            }

            $locked->status = FolioStatus::Voided;
            $locked->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('folio.voided')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'folio_id' => $locked->id,
                ])
                ->log('Folio voided');

            return FolioStatusResult::ok($locked);
        });
    }
}
