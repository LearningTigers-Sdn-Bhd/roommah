<?php

declare(strict_types=1);

namespace App\Data\Channels;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A plan occupancy an OTA line can map to: one option per rate plan and room type pair.
 */
#[TypeScript]
final class ChannelEstatellOptionData extends Data
{
    /**
     * @param  list<int>  $occupancies
     */
    public function __construct(
        public string $value,
        public int $roomTypeId,
        public string $roomType,
        public string $ratePlan,
        public bool $perRoom,
        public array $occupancies,
    ) {}
}
