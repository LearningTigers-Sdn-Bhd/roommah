<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;

/**
 * Reverses a folio discount line and its child tax-reduction lines while keeping the parent charge intact.
 */
final class RemoveDiscount
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private ReverseLine $reverseLine,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, FolioLine $discountLine): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $discountLine->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        return DB::transaction(function () use ($actor, $discountLine): PostingResult {
            $current = FolioLine::query()
                ->where('property_id', $discountLine->property_id)
                ->findOrFail($discountLine->id);

            $businessDate = $this->openBusinessDate->lockForProperty($current->property_id);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $folioIds = $this->reverseLine->collectAffectedFolioIds($current);
            $folios = Folio::query()
                ->where('property_id', $current->property_id)
                ->whereIn('id', $folioIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $folio = $folios->get($current->folio_id);

            if (! $folio instanceof Folio) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $charge = $current->parent;

            if ($current->kind !== TransactionKind::Adjustment
                || $current->reversal_of_id !== null
                || $charge === null
                || $charge->kind !== TransactionKind::Charge) {
                return PostingResult::refused(PostingResult::REFUSAL_NOT_A_DISCOUNT);
            }

            if ($current->reversal()->exists() || $charge->reversal()->exists()) {
                return PostingResult::refused(PostingResult::REFUSAL_ALREADY_REVERSED);
            }

            foreach ($folios as $affectedFolio) {
                if ($affectedFolio->status !== FolioStatus::Open) {
                    return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
                }
            }

            $lines = $this->reverseLine->post($actor, $current, $businessDate->toDateString(), null);
            $propertyId = $folio->property_id;

            activity()
                ->performedOn($folio->loadMissing('reservation')->reservation)
                ->causedBy($actor)
                ->event('folio.discount_removed')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $current->id,
                    'charge_line_id' => $charge->id,
                    'reversal_line_id' => $lines[0]->id,
                    'posting_group' => $lines[0]->posting_group,
                    'amount' => $lines[0]->amount,
                    'posting_date' => $businessDate->toDateString(),
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Folio discount removed');

            return PostingResult::posted($lines);
        });
    }
}
