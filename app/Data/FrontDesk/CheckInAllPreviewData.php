<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CheckInAllPreviewData extends Data
{
    /**
     * @param  list<array{unitId: int, label: string, guest: string|null, room: string|null, cardsMissing: int, ready: bool, endedStay: bool, moveTotal: string|null, needsNationality: bool, note: string|null, collection: CheckInCollectionData|null}>  $units
     */
    public function __construct(
        public array $units,
        public bool $canCheckInWithoutCard,
        public ?string $error = null,
        public ?CheckInAllEndedStayData $endedStay = null,
    ) {}

    public static function refused(string $error): self
    {
        return new self([], false, $error);
    }
}
