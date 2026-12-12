<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\PostNightLines;
use App\Actions\Folio\ReverseLine;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\Folio\Folio;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Reservations\NightPriceChangePreview;
use App\Services\Reservations\PlannedNightPrice;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Changes nightly prices on an open unit (Confirmed or CheckedIn).
 * Uses the audited ledger lock order (open business date -> unit -> folios in ascending ID order)
 * and performs atomic reversal + replacement with fresh idempotency keys on posted nights.
 */
final class ChangeNightPrice
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private NightPriceChangePreview $preview,
        private ReverseLine $reverseLine,
        private PostNightLines $postNightLines,
        private UnitNightPricer $pricer,
    ) {}

    /**
     * @param  list<int>  $nightIds
     */
    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        array $nightIds,
        string $price,
        string $reason,
        ?string $expectedDifference = null,
    ): NightPriceResult {
        if (trim($reason) === '') {
            return NightPriceResult::refused(NightPriceResult::REFUSAL_REASON_REQUIRED);
        }

        if (! $this->pricer->hasPermission($actor, $unit->property_id, PermissionEnum::ReservationsChangePrice)) {
            return NightPriceResult::refused(NightPriceResult::REFUSAL_PERMISSION_DENIED);
        }

        try {
            return DB::transaction(function () use ($actor, $unit, $nightIds, $price, $reason, $expectedDifference): NightPriceResult {
                // Lock open business date FIRST to match audited ReverseLine / PostRoomCharges lock order.
                $lockedBusinessDate = $this->openBusinessDate->lockForProperty($unit->property_id)?->toDateString();
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);
                Folio::query()->where('property_id', $locked->property_id)->where('reservation_id', $locked->reservation_id)->orderBy('id')->lockForUpdate()->get();

                $plan = $this->preview->plan($locked, $nightIds, $price, $lockedBusinessDate);

                if ($plan->isRefused()) {
                    return NightPriceResult::refused((string) $plan->refusal);
                }

                if ($expectedDifference !== null && $plan->difference !== null) {
                    if (! BigDecimal::of($expectedDifference)->isEqualTo($plan->difference->getAmount())) {
                        return NightPriceResult::refused(NightPriceResult::REFUSAL_PREVIEW_STALE);
                    }
                }

                if ($plan->nights === []) {
                    return NightPriceResult::done(0, 0);
                }

                $amount = (string) BigDecimal::of($price)->toScale(2);
                $oldAmounts = [];

                foreach ($plan->nights as $planned) {
                    $oldAmounts[$planned->night->id] = $planned->night->amount;
                    $planned->night->forceFill(['override_amount' => $amount, 'amount' => $amount])->save();

                    if (! $planned->charged) {
                        continue;
                    }

                    foreach ($planned->liveLines as $line) {
                        $reversed = ($this->reverseLine)($actor, $line);

                        if ($reversed->isRefused()) {
                            throw ActionRefused::because('Could not reverse existing room charge.', (string) $reversed->refusal);
                        }
                    }

                    ($this->postNightLines)(
                        $actor,
                        $locked,
                        $planned->night,
                        $planned->quote,
                        $planned->targets,
                        (string) $plan->businessDate,
                        null,
                        __(':description · night of :date, corrected', [
                            'description' => $planned->quote->charges[0]->description,
                            'date' => $planned->night->date->translatedFormat('j M'),
                        ]),
                    );
                }

                $corrected = count(array_filter($plan->nights, static fn (PlannedNightPrice $p): bool => $p->charged));

                activity()
                    ->performedOn($locked->reservation)
                    ->causedBy($actor)
                    ->event('reservation.night_price_changed')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'reservation_unit_id' => $locked->id,
                        'nights' => array_map(static fn (PlannedNightPrice $p): array => [
                            'unit_night_id' => $p->night->id,
                            'date' => $p->night->date->toDateString(),
                            'old_amount' => $oldAmounts[$p->night->id],
                            'new_amount' => $amount,
                            'charged' => $p->charged,
                            'fix_key' => $p->fixKey,
                        ], $plan->nights),
                        'difference' => $plan->difference !== null ? (string) $plan->difference->getAmount() : '0.00',
                        'reason' => trim($reason),
                        'business_date' => $plan->businessDate,
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Night price changed');

                return NightPriceResult::done(count($plan->nights), $corrected);
            });
        } catch (ActionRefused $refused) {
            return NightPriceResult::refused($refused->errorCode);
        }
    }
}
