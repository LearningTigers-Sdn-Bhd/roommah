<?php

declare(strict_types=1);

namespace App\Services\BusinessDates;

final readonly class IssuedDocumentNumber
{
    public function __construct(
        public int $number,
        public int $year,
        public string $reference,
    ) {}
}
