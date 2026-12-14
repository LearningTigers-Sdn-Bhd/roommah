<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\StayExtras;
use App\Services\Reservations\UnitPartyChangePreview;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Updates adult/child counts and child ages on an open room unit using UnitPartyChangePreview.
 */
final class ChangeUnitParty
{
    public function __construct(
        private UnitPartyChangePreview $preview,
        private StayExtras $stayExtras,
    ) {}

    /**
     * @param  list<int>  $childAges
     */
    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        int $adults,
        array $childAges,
        ?string $expectedAfter = null,
        bool $fromChannel = false,
    ): ReservationUnit {
        return DB::transaction(function () use ($actor, $unit, $adults, $childAges, $expectedAfter, $fromChannel): ReservationUnit {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);
            $plan = $this->preview->plan($locked, $adults, $childAges, $fromChannel);

            if ($plan->isRefused()) {
                throw ActionRefused::because('Unable to change unit guests: '.$plan->refusal, (string) $plan->refusal);
            }

            if ($expectedAfter !== null && ! BigDecimal::of($expectedAfter)->isEqualTo($plan->after)) {
                throw ActionRefused::because(
                    'The unit price preview changed before saving. Review the updated total and confirm again.',
                    UnitPartyChangePreview::REFUSAL_PREVIEW_STALE,
                );
            }

            $locked->forceFill(['adults' => $plan->adults, 'children' => count($plan->childAges)])->save();
            $locked->childAges()->delete();

            if ($plan->childAges !== []) {
                $locked->childAges()->createMany(array_map(static fn (int $age): array => ['age' => $age], $plan->childAges));
            }

            foreach ($plan->nights as $row) {
                if (! $row['changes'] || $row['price'] === null) {
                    continue;
                }

                $row['night']->forceFill([
                    'base_amount' => (string) $row['price']->base->getAmount(),
                    'extra_amount' => (string) $row['price']->extra->getAmount(),
                    'supplement_amount' => (string) $row['price']->supplement->getAmount(),
                    'discount_amount' => (string) $row['price']->discountAmount->getAmount(),
                    'amount' => (string) $row['price']->net()->getAmount(),
                ])->save();
            }

            $this->stayExtras->partyChanged($actor, $locked);

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.party_changed')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'adults' => $plan->adults,
                    'child_ages' => $plan->childAges,
                    'before' => $plan->before,
                    'after' => $plan->after,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Unit guests changed');

            return $locked->refresh();
        });
    }
}
