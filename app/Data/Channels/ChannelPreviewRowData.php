<?php

declare(strict_types=1);

namespace App\Data\Channels;

use App\Enums\Channels\ChannelSupport;
use App\Services\Channels\ChannelStructurePair;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One room type and rate plan pair in the sync preview, with the reason it is skipped when it is.
 */
#[TypeScript]
final class ChannelPreviewRowData extends Data
{
    public function __construct(
        public string $roomType,
        public string $ratePlan,
        public ChannelSupport $support,
        public string $supportLabel,
        public ?string $detail,
    ) {}

    public static function fromPair(ChannelStructurePair $pair): self
    {
        return new self(
            roomType: $pair->roomType->name,
            ratePlan: $pair->ratePlan->name,
            support: $pair->result->support,
            supportLabel: $pair->result->support->label(),
            detail: $pair->result->detail,
        );
    }
}
