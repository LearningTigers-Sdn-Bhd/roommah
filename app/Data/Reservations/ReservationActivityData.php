<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationActivityData extends Data
{
    public function __construct(
        public int $id,
        public string $event,
        public string $description,
        public ?string $causerName,
        public string $createdAt,
    ) {}
}
