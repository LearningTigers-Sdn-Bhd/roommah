<?php

declare(strict_types=1);

namespace App\Data\Channels;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One OTA in the admin Channels tab: whether it can be connected, and the connection when there is one.
 */
#[TypeScript]
final class ChannelOtaRowData extends Data
{
    public function __construct(
        public int $otaChannelId,
        public string $name,
        public ?string $channexCode,
        public bool $isConnectable,
        public ?string $note,
        public ?int $connectionId,
        public ?string $status,
        public ?string $statusLabel,
        public ?string $hotelId,
        public ?string $lastError,
        public bool $canActivate,
        public bool $canPause,
        public bool $canResume,
        public bool $canConnect,
        public bool $canImport = false,
        public int $bookings30d = 0,
    ) {}
}
