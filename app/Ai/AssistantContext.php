<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enums\AiAssistant\AiPlace;
use App\Models\AiAssistant\AiConnection;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;

final readonly class AssistantContext
{
    private function __construct(
        public int $propertyId,
        public ?int $stayId,
        public ?int $grantId,
        public AiPlace $place,
        public ?int $connectionId = null,
    ) {}

    public static function lobby(Property $property): self
    {
        return new self($property->id, null, null, AiPlace::Lobby);
    }

    public static function api(Property $property, AiConnection $connection): self
    {
        return new self($property->id, null, null, AiPlace::Api, $connection->id);
    }

    /** The stay and grant come from RequireStayAccess, never from chat input. */
    public static function stay(Property $property, ReservationUnit $stay, int $grantId): self
    {
        return new self($property->id, $stay->id, $grantId, AiPlace::Stay);
    }
}
