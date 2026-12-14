<?php

declare(strict_types=1);

namespace App\Ai;

use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;

final readonly class AssistantContext
{
    private function __construct(
        public int $propertyId,
        public ?int $stayId,
        public ?int $grantId,
    ) {}

    public static function lobby(Property $property): self
    {
        return new self($property->id, null, null);
    }

    /** The stay and grant come from RequireStayAccess, never from chat input. */
    public static function stay(Property $property, ReservationUnit $stay, int $grantId): self
    {
        return new self($property->id, $stay->id, $grantId);
    }
}
