<?php

declare(strict_types=1);

namespace App\Integrations\Ttlock;

final readonly class TtlockLock
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $batteryPercent,
        public bool $hasGateway,
    ) {}
}
