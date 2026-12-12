<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\PostingResult;
use App\Actions\Folio\ReverseLine;
use App\Actions\Folio\TaxWaiverResult;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Reservations\TaxWaiverReason;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\Reservations\UnitNight;
use App\Models\User;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Waives chosen waivable taxes on a reservation unit for future scheduled nights and reverses any live
 * posted tax lines on that unit's nights/day-use charges (including collected taxes split onto unit folios).
 */
final class WaiveUnitTax
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private ReverseLine $reverseLine,
        private StayLedgerRepository $stays,
        private StaffProperties $staffProperties,
    ) {}

    /**
     * @param  list<int>  $taxIds
     */
    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        array $taxIds,
        TaxWaiverReason $reason,
        ?string $paidTo,
        string $reference,
    ): TaxWaiverResult {
        if (! $this->staffProperties->mayWorkAt($actor, $unit->property_id)) {
            return TaxWaiverResult::refused(TaxWaiverResult::REFUSAL_UNIT_NOT_WAIVABLE);
        }

        return DB::transaction(function () use ($actor, $unit, $taxIds, $reason, $paidTo, $reference): TaxWaiverResult {
            $locked = ReservationUnit::query()
                ->where('property_id', $unit->property_id)
                ->with(['property', 'reservation'])
                ->lockForUpdate()
                ->findOrFail($unit->id);

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn, UnitStatus::CheckedOut], true)) {
                return TaxWaiverResult::refused(TaxWaiverResult::REFUSAL_UNIT_NOT_WAIVABLE);
            }

            $uniqueTaxIds = array_values(array_unique($taxIds));
            $taxes = Tax::query()
                ->where('property_id', $locked->property_id)
                ->whereIn('id', $uniqueTaxIds)
                ->orderBy('id')
                ->get();

            if ($uniqueTaxIds === [] || $taxes->count() !== count($uniqueTaxIds)) {
                return TaxWaiverResult::refused(TaxWaiverResult::REFUSAL_TAX_NOT_FOUND);
            }

            if ($taxes->contains(static fn (Tax $t): bool => ! $t->can_be_waived)) {
                return TaxWaiverResult::refused(TaxWaiverResult::REFUSAL_TAX_NOT_WAIVABLE);
            }

            $nationality = $this->stays->nationalityForUnit($locked);
            $propertyCountry = strtoupper((string) $locked->property->country_code);

            if ($taxes->contains(static fn (Tax $t): bool => $t->foreign_guests_only && $nationality !== null && strtoupper($nationality) === $propertyCountry)) {
                return TaxWaiverResult::refused(TaxWaiverResult::REFUSAL_TAX_NOT_APPLICABLE);
            }

            if ($locked->taxWaivers()->whereIn('tax_id', $uniqueTaxIds)->exists()) {
                return TaxWaiverResult::refused(TaxWaiverResult::REFUSAL_ALREADY_WAIVED);
            }

            $lines = $this->liveTaxLines($locked, $taxes);
            $businessDate = null;

            if ($lines->isNotEmpty()) {
                $businessDate = $this->openBusinessDate->lockForProperty($locked->property_id);

                if ($businessDate === null) {
                    return TaxWaiverResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
                }

                $folioIds = array_values(array_unique($lines->pluck('folio_id')->map(static fn (mixed $id): int => (int) $id)->all()));
                sort($folioIds);
                $folios = Folio::query()
                    ->where('property_id', $locked->property_id)
                    ->whereIn('id', $folioIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($folios->contains(static fn (Folio $f): bool => $f->status !== FolioStatus::Open)) {
                    return TaxWaiverResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
                }
            }

            $trimmedPaidTo = $reason->needsPaidTo() ? trim((string) $paidTo) : null;
            $trimmedRef = trim($reference);

            foreach ($taxes as $tax) {
                $waiver = new ReservationUnitTaxWaiver([
                    'tax_id' => $tax->id,
                    'reason' => $reason,
                    'paid_to' => $trimmedPaidTo,
                    'reference' => $trimmedRef,
                ]);
                $waiver->property_id = $locked->property_id;
                $waiver->reservation_unit_id = $locked->id;
                $waiver->user_id = $actor->id;
                $waiver->save();
            }

            if ($businessDate !== null) {
                $postingDate = $businessDate->toDateString();
                $postingGroup = (string) Str::uuid();

                foreach ($lines as $line) {
                    $this->reverseLine->post($actor, $line, $postingDate, null, $postingGroup);
                }
            }

            $propertyId = $locked->property_id;

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_tax_waived')
                ->withProperties([
                    'property_id' => $propertyId,
                    'reservation_unit_id' => $locked->id,
                    'tax_ids' => $taxes->pluck('id')->all(),
                    'reason' => $reason->value,
                    'paid_to' => $trimmedPaidTo,
                    'reference' => $trimmedRef,
                    'reversed_line_ids' => $lines->pluck('id')->all(),
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Unit tax waived');

            return TaxWaiverResult::done($lines->count());
        });
    }

    /**
     * @param  Collection<int, Tax>  $taxes
     * @return Collection<int, FolioLine>
     */
    private function liveTaxLines(ReservationUnit $unit, Collection $taxes): Collection
    {
        $nightIds = $unit->nights()->pluck('id')->all();
        $nightMorph = (new UnitNight)->getMorphClass();
        $unitMorph = $unit->getMorphClass();

        return FolioLine::query()
            ->where('property_id', $unit->property_id)
            ->where('kind', TransactionKind::Tax->value)
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversal')
            ->whereIn('transaction_code_id', $taxes->pluck('transaction_code_id')->all())
            ->whereHas('parent', static fn (Builder $parent) => $parent
                ->where('property_id', $unit->property_id)
                ->where(static fn (Builder $sources) => $sources
                    ->when($nightIds !== [], static fn (Builder $q) => $q->where(static fn (Builder $n) => $n->where('source_type', $nightMorph)->whereIn('source_id', $nightIds)))
                    ->orWhere(static fn (Builder $d) => $d->where('source_type', $unitMorph)->where('source_id', $unit->id)->where('idempotency_key', 'dayuse:'.$unit->id))))
            ->orderBy('id')
            ->get();
    }
}
