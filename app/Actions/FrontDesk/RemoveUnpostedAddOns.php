<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\RemoveUnitAddOn;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;

final class RemoveUnpostedAddOns
{
    public function __construct(private RemoveUnitAddOn $removeUnitAddOn) {}

    /**
     * @return list<int>
     */
    public function __invoke(?User $actor, ReservationUnit $unit): array
    {
        $removed = [];

        foreach ($unit->addOns()->whereNull('folio_line_id')->orderBy('id')->get() as $addOn) {
            ($this->removeUnitAddOn)($actor, $unit, $addOn);
            $removed[] = $addOn->id;
        }

        return $removed;
    }
}
