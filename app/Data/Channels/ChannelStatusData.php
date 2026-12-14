<?php

declare(strict_types=1);

namespace App\Data\Channels;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The Channex card: where the property stands, and the background sync progress.
 */
#[TypeScript]
final class ChannelStatusData extends Data
{
    public function __construct(
        public bool $configured,
        public string $status,
        public ?string $statusLabel,
        public ?string $externalPropertyId,
        public ?string $pausedUntil,
        public ?string $structureSyncedAt,
        public ?string $changesSentAt,
        public ?string $fullSyncedAt,
        public ?string $lastError,
        public int $waitingChanges,
        public string $syncState,
        public int $syncDone,
        public int $syncTotal,
        public ?string $syncMessage,
        public bool $syncWaiting = false,
    ) {}
}
