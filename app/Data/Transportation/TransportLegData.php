<?php

declare(strict_types=1);

namespace App\Data\Transportation;

use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;

/**
 * What staff set on one leg. `time` is the boat's time for a charter or own boat, or a road leg's pick-up time.
 */
final readonly class TransportLegData
{
    public function __construct(
        public TransportMode $mode,
        public TransportDirection $direction,
        public TransportChargeType $chargeType,
        public ?int $routeId = null,
        public ?string $time = null,
        public int $part = 1,
        public ?string $flightNumber = null,
        public ?int $bags = null,
        public ?string $note = null,
        public ?string $handoverNote = null,
        public ?int $departureId = null,
        public ?int $runId = null,
    ) {}
}
