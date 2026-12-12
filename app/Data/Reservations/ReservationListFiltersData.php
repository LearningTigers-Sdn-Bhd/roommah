<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\ReservationViewRule;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationListFiltersData extends Data
{
    public function __construct(
        public string $tab,
        public ReservationViewRule $rule,
        public string $stayMode,
        public ?string $from,
        public ?string $to,
        public bool $showsEveryone,
        public string $sort,
        public ?ReservationStatus $status = null,
        public bool $excludeCancelled = false,
        public ?int $bookingSourceId = null,
        public ?int $companyId = null,
        public ?int $salesPersonId = null,
        public ?int $marketSegmentId = null,
        public ?RemarkKind $remarkKind = null,
        public ?string $search = null,
    ) {}
}
