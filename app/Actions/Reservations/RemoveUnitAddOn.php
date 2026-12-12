<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Removes an unposted scheduled add-on from an open reservation unit.
 */
final class RemoveUnitAddOn
{
    public function __invoke(User $actor, ReservationUnit $unit, UnitAddOn $addOn): void
    {
        DB::transaction(function () use ($actor, $unit, $addOn): void {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                throw ActionRefused::because('This unit is closed, so its add-ons cannot change.', 'unit_not_open');
            }

            $row = $locked->addOns()->whereKey($addOn->id)->lockForUpdate()->first();

            if (! $row instanceof UnitAddOn) {
                throw ActionRefused::because('This add-on does not belong to the unit.', 'add_on_not_found', 404);
            }

            $posted = $row->folio_line_id !== null || FolioLine::query()
                ->where('property_id', $locked->property_id)
                ->where('idempotency_key', 'addon:'.$row->id)
                ->exists();

            if ($posted) {
                throw ActionRefused::because('This add-on has already been posted to the folio and cannot be removed.', 'add_on_already_posted');
            }

            $addOnId = $row->id;
            $row->delete();

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.add_on_removed')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'unit_add_on_id' => $addOnId,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Add-on removed from unit');
        });
    }
}
