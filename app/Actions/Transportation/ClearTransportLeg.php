<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use App\Services\Transportation\TransportLegAccess;
use Illuminate\Support\Facades\DB;

final class ClearTransportLeg
{
    public function __construct(
        private readonly TransportLegAccess $access,
        private readonly SyncLegCharge $syncCharge,
        private readonly PlaceTransferOnRun $placeTransfer,
    ) {}

    /**
     * Removes one leg ("not set" or "no transfer") with its unposted charge rows. A road transfer's later parts move
     * down by one, so parts never have gaps. The unit's time stays as it is.
     *
     * @return bool True when the leg's charge was already posted and stays on the folio.
     */
    public function __invoke(User $actor, ReservationUnit $unit, TransportMode $mode, TransportDirection $direction, int $part = 1): bool
    {
        return DB::transaction(function () use ($actor, $unit, $mode, $direction, $part): bool {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);
            $this->access->assertCanChange($locked, $mode, $direction);

            $legs = UnitTransportLeg::query()
                ->where('property_id', $locked->property_id)
                ->where('reservation_unit_id', $locked->id)
                ->where('mode', $mode->value)
                ->where('direction', $direction->value)
                ->where('part', '>=', $part)
                ->orderBy('part')
                ->lockForUpdate()
                ->get();

            $leg = $legs->first();

            if ($leg === null || $leg->part !== $part) {
                return false;
            }

            $postedKept = $this->syncCharge->removeUnposted($actor, $locked, $leg);
            $leg->delete();
            if ($mode === TransportMode::Road && $leg->transport_run_id !== null) {
                $this->placeTransfer->removeEmpty($locked->property_id, $leg->transport_run_id);
            }

            foreach ($legs->skip(1) as $later) {
                $later->forceFill(['part' => $later->part - 1])->save();
            }

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.transport_leg_cleared')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'mode' => $mode->value,
                    'direction' => $direction->value,
                    'part' => $part,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log($direction->label($mode).' removed');

            return $postedKept;
        });
    }
}
