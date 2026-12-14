<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use stdClass;

#[TypeScript]
final class CommissionBookingAmountsData extends Data
{
    /** @param array{booking_engine: string, channel_manager: string} $commissions */
    public function __construct(
        public readonly string $currency,
        public readonly string $value,
        public readonly array $commissions,
        public readonly string $outstanding,
    ) {}

    public static function fromRow(stdClass $row): self
    {
        return new self(
            $row->currency,
            $row->value,
            ['booking_engine' => $row->booking_engine, 'channel_manager' => $row->channel_manager],
            $row->outstanding,
        );
    }
}
