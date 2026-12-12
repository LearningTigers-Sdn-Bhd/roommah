<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use App\Models\Catalogues\Discount;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Model;

/**
 * Contract implemented by ReservationUnit so Folio (Level 5) can route and post charges without depending upward on Reservations (Level 6).
 */
interface BillableUnit
{
    public function unitId(): int;

    public function unitPropertyId(): int;

    public function unitReservationId(): int;

    public function unitProperty(): Property;

    public function unitReservation(): BillableReservation;

    public function unitDiscount(): ?Discount;

    public function unitIsCheckedIn(): bool;

    public function unitIsCheckedOut(): bool;

    public function unitIsBed(): bool;

    public function unitGuestCount(): int;

    public function asModel(): Model;
}
