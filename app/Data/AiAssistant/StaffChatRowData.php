<?php

declare(strict_types=1);

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What staff see about one chat. Guests never receive this class. */
#[TypeScript]
final class StaffChatRowData extends Data
{
    public function __construct(
        public string $id,
        public string $place,
        public string $status,
        public ?string $escalatedAt,
        public ?string $lastAt,
        public ?string $preview,
        public int $turns,
        public ?string $roomNumber,
        public ?string $guestName,
        public ?int $reservationId,
        public ?int $stayId,
        public ?string $resolvedAt,
        public ?string $resolvedByName,
    ) {}
}
