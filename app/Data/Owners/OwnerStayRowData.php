<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One stay in one of the owner's rooms. It carries counts and dates only: never a guest, a contact, a confirmation code,
 * a note or another room of the same booking. The amount is null unless the property shows amounts to owners.
 */
#[TypeScript]
final class OwnerStayRowData extends Data
{
    public function __construct(
        public string $roomNumber,
        public string $roomTypeName,
        public string $firstNight,
        public string $lastNight,
        public int $nights,
        public string $guests,
        public string $status,
        public string $statusLabel,
        public ?string $source,
        public ?string $amount,
    ) {}
}
