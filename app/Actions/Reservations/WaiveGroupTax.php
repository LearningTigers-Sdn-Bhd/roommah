<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\TaxWaiverReason;
use App\Exceptions\ActionRefused;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Waives one tax on several units of a booking, all or none. A unit that already has the waiver is left alone. */
final class WaiveGroupTax
{
    public function __construct(private WaiveUnitTax $waiveUnitTax) {}

    /** @param list<int> $unitIds */
    public function __invoke(User $actor, Reservation $reservation, array $unitIds, int $taxId, TaxWaiverReason $reason, ?string $paidTo, string $reference): void
    {
        DB::transaction(function () use ($actor, $reservation, $unitIds, $taxId, $reason, $paidTo, $reference): void {
            $units = ReservationUnit::query()->where('property_id', $reservation->property_id)
                ->where('reservation_id', $reservation->id)->whereKey($unitIds)
                ->whereDoesntHave('taxWaivers', static fn ($waivers) => $waivers->where('tax_id', $taxId))
                ->orderBy('id')->get();

            foreach ($units as $unit) {
                $result = ($this->waiveUnitTax)($actor, $unit, [$taxId], $reason, $paidTo, $reference);

                if ($result->isRefused()) {
                    throw ActionRefused::because(__('The tax could not be marked as paid.'), (string) $result->refusal);
                }
            }
        });
    }
}
