<?php

declare(strict_types=1);

namespace App\Services\Availability;

final readonly class WholeRoom
{
    /**
     * @param  list<int>  $bedIds
     */
    public function __construct(
        public int $roomId,
        public string $label,
        public array $bedIds,
    ) {}
}
