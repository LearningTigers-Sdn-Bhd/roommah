<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Contract implemented by Reservation so Folio (Level 5) can bill a reservation without depending upward on Reservations (Level 6).
 */
interface BillableReservation
{
    public function reservationId(): int;

    public function reservationPropertyId(): int;

    public function reservationProperty(): Property;

    public function reservationBookerGuestId(): int;

    public function reservationCompanyId(): ?int;

    public function reservationCollectedTaxesPayer(): ?string;

    public function reservationCreatedAt(): ?CarbonImmutable;

    public function asModel(): Model;
}
