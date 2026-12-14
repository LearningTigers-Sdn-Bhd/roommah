<?php

declare(strict_types=1);

namespace App\Data\Channels;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One line of the map page: an OTA room, rate and guest count, and the Roommah plan it is mapped to.
 */
#[TypeScript]
final class ChannelMapRowData extends Data
{
    public function __construct(
        public string $key,
        public string $roomCode,
        public string $roomTitle,
        public string $rateCode,
        public string $rateTitle,
        public ?int $occupancy,
        public ?string $ratePlanMappingId,
        public bool $isPrimary,
        public ?string $rateType,
    ) {}
}
