<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\SyncReservationStatus;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Cancels selected units of a reservation atomically (all or nothing).
 */
final class CancelUnits
{
    public function __construct(
        private CancelUnit $cancelUnit,
        private SyncReservationStatus $syncReservationStatus,
    ) {}

    /**
     * @param  list<int>  $unitIds
     * @param  array<int, string|null>  $expectedFees
     */
    public function __invoke(
        ?User $actor,
        Reservation $reservation,
        array $unitIds,
        bool $doNotCharge = false,
        ?string $reason = null,
        bool $removeAddOns = false,
        array $expectedFees = [],
    ): CancelUnitsResult {
        $refused = null;

        try {
            return DB::transaction(function () use ($actor, $reservation, $unitIds, $doNotCharge, $reason, $removeAddOns, $expectedFees, &$refused): CancelUnitsResult {
                $units = $reservation->units()->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get();

                if ($units->isEmpty()) {
                    $refused = CancelUnitsResult::refused(CancelUnitsResult::REFUSAL_NO_UNITS);

                    throw new RuntimeException('cancel-units-refused');
                }

                $reason = filled($reason) ? trim((string) $reason) : null;
                $total = BigDecimal::zero();

                foreach ($units as $unit) {
                    /** @var ReservationUnit $unit */
                    $result = ($this->cancelUnit)(
                        $actor,
                        $unit,
                        $doNotCharge,
                        $reason,
                        $expectedFees[$unit->id] ?? null,
                        $removeAddOns,
                    );

                    if ($result->isRefused()) {
                        $refused = CancelUnitsResult::refused((string) $result->refusal, $unit->id);

                        throw new RuntimeException('cancel-units-refused');
                    }

                    $total = $total->plus((string) $result->fee);
                }

                $locked = Reservation::query()->where('property_id', $reservation->property_id)->lockForUpdate()->findOrFail($reservation->id);
                ($this->syncReservationStatus)($locked);

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('reservation.cancelled')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'reservation_unit_ids' => $units->modelKeys(),
                        'count' => $units->count(),
                        'total_fee' => (string) $total->toScale(2),
                        'did_not_charge' => $doNotCharge,
                        'reason' => $reason,
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Reservation cancelled');

                return CancelUnitsResult::done($locked, $units->count(), (string) $total->toScale(2));
            });
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'cancel-units-refused' && $refused instanceof CancelUnitsResult) {
                return $refused;
            }

            throw $exception;
        }
    }
}
