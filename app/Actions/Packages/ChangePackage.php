<?php

declare(strict_types=1);

namespace App\Actions\Packages;

use App\Actions\FrontDesk\CancelUnits;
use App\Actions\FrontDesk\ChangeGroupDates;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChangePackage
{
    public function __construct(private ChangeGroupDates $move, private CancelUnits $cancel) {}

    public function __invoke(User $actor, Reservation $reservation, ?string $arrival): void
    {
        DB::transaction(function () use ($actor, $reservation, $arrival): void {
            $link = DB::table('package_stays')->where('property_id', $reservation->property_id)->where('reservation_id', $reservation->id)->lockForUpdate()->first();
            abort_unless($link !== null, 404);
            $units = $reservation->units()->where('property_id', $reservation->property_id)->orderBy('id')->lockForUpdate()->get();
            if ($arrival === null && $units->every(fn ($unit): bool => $unit->status === UnitStatus::Cancelled)) {
                return;
            }
            $first = $units->firstOrFail();
            if ($arrival === null) {
                $result = ($this->cancel)($actor, $reservation, array_values($units->modelKeys()));
            } else {
                $start = CarbonImmutable::parse($arrival);
                $delta = (int) $first->arrival_date->diffInDays($start, false);
                $result = ($this->move)($actor, $reservation, array_values($units->modelKeys()), $start, $first->departure_date->addDays($delta));
                if ($reservation->id === $link->selling_reservation_id) {
                    DB::update('UPDATE package_external_legs SET arrival_date = arrival_date + ?::integer, departure_date = departure_date + ?::integer WHERE property_id = ? AND selling_reservation_id = ?', [$delta, $delta, $reservation->property_id, $reservation->id]);
                }
            }
            if ($result->isRefused()) {
                throw ValidationException::withMessages(['reservation' => __('Check availability, posted charges and cancellation settings.').' '.$result->refusal]);
            }
        }, 3);
    }
}
