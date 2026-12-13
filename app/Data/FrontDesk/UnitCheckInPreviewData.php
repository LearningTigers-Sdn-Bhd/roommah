<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use App\Enums\FrontDesk\CheckInRoomState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class UnitCheckInPreviewData extends Data
{
    /**
     * @param  list<array{value: string, label: string}>  $countries
     */
    public function __construct(
        public ?string $room,
        public CheckInRoomState $roomState,
        public int $cardsMissing,
        public bool $cardRequired,
        public bool $canCheckInWithoutCard,
        public bool $needsNationality,
        public array $countries,
        public bool $creditExceeded,
        public bool $canOverrideCredit,
        public ?CheckInCollectionData $collection,
        public ?string $error = null,
        public ?UnitAuditPendingData $auditPending = null,
        public ?EndedStayCheckInData $endedStay = null,
    ) {}

    public static function refused(string $error): self
    {
        return new self(
            room: null,
            roomState: CheckInRoomState::None,
            cardsMissing: 0,
            cardRequired: false,
            canCheckInWithoutCard: false,
            needsNationality: false,
            countries: [],
            creditExceeded: false,
            canOverrideCredit: false,
            collection: null,
            error: $error,
        );
    }
}
