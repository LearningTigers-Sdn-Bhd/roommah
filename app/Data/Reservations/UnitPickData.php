<?php

declare(strict_types=1);

namespace App\Data\Reservations;

final readonly class UnitPickData
{
    public function __construct(
        public int $unitIndex,
        public ?int $roomId = null,
        public ?int $bedId = null,
    ) {}
}
