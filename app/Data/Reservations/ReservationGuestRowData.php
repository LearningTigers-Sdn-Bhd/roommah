<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationGuestRowData extends Data
{
    /**
     * @param  list<string>  $roles
     */
    public function __construct(
        public ?int $guestId,
        public ?string $name,
        public ?string $phone,
        public ?string $email,
        public ?string $nationalityCode,
        public ?int $unitId,
        public ?string $unitLabel,
        public ?string $unitStatus,
        public bool $isPrimary,
        public bool $isBooker,
        public array $roles,
    ) {}
}
