<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Folio\LineTaxes;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reverses chosen live tax child lines of a posted charge (including collected taxes split onto another folio).
 */
final class RemoveLineTax
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private LineTaxes $lineTaxes,
        private ReverseLine $reverseLine,
        private StaffProperties $staffProperties,
    ) {}

    /**
     * @param  list<int>  $taxLineIds
     */
    public function __invoke(User $actor, FolioLine $charge, array $taxLineIds, string $reason): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $charge->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        return DB::transaction(function () use ($actor, $charge, $taxLineIds, $reason): PostingResult {
            $propertyId = $charge->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $current = FolioLine::query()->where('property_id', $propertyId)->findOrFail($charge->id);
            $uniqueIds = array_values(array_unique($taxLineIds));
            $taxLines = $current->children()
                ->where('property_id', $propertyId)
                ->where('kind', TransactionKind::Tax->value)
                ->whereIn('id', $uniqueIds)
                ->orderBy('id')
                ->get();

            $folioIds = array_values(array_unique([$current->folio_id, ...$taxLines->pluck('folio_id')->all()]));
            sort($folioIds);

            $folios = Folio::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $folioIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $folio = $folios->get($current->folio_id);

            if (! $folio instanceof Folio) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $refusal = $this->lineTaxes->chargeRefusal($current, $folio);

            if ($refusal !== null) {
                return PostingResult::refused($refusal);
            }

            foreach ($folios as $affectedFolio) {
                if ($affectedFolio->status !== FolioStatus::Open) {
                    return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
                }
            }

            if ($uniqueIds === [] || $taxLines->count() !== count($uniqueIds)) {
                return PostingResult::refused(PostingResult::REFUSAL_TAX_NOT_ON_LINE);
            }

            if ($taxLines->contains(static fn (FolioLine $tl): bool => $tl->reversal()->exists())) {
                return PostingResult::refused(PostingResult::REFUSAL_ALREADY_REVERSED);
            }

            $date = $businessDate->toDateString();
            $postingGroup = (string) Str::uuid();
            $reversals = [];

            foreach ($taxLines as $taxLine) {
                $reversals = [...$reversals, ...$this->reverseLine->post($actor, $taxLine, $date, null, $postingGroup)];
            }

            activity()
                ->performedOn($folio->loadMissing('reservation')->reservation)
                ->causedBy($actor)
                ->event('folio.line_tax_removed')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $current->id,
                    'posting_group' => $postingGroup,
                    'reason' => trim($reason),
                    'tax_line_ids' => $taxLines->pluck('id')->all(),
                    'posting_date' => $date,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Folio line tax removed');

            return PostingResult::posted($reversals);
        });
    }
}
