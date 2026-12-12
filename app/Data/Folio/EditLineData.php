<?php

declare(strict_types=1);

namespace App\Data\Folio;

final readonly class EditLineData
{
    /** @param list<int> $taxIds */
    public function __construct(
        public string $description,
        public string $amount,
        public int $quantity,
        public array $taxIds,
    ) {}
}
