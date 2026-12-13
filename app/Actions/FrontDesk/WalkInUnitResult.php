<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

final readonly class WalkInUnitResult
{
    public function __construct(
        public int $unitId,
        public string $label,
        public ?string $refusal,
        public bool $paymentRefused,
        public string $collected,
    ) {}

    public function isCheckedIn(): bool
    {
        return $this->refusal === null;
    }
}
