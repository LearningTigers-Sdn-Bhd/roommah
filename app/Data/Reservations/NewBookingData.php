<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Models\Reservations\BookingSource;

final readonly class NewBookingData
{
    /**
     * @param  list<NewUnitData>  $units
     * @param  list<NewBookingGuestData>  $guests
     * @param  list<UnitPickData>  $picks
     * @param  array<string, string>  $remarks
     */
    public function __construct(
        public BookingSource $bookingSource,
        public array $units,
        public array $guests,
        public array $picks = [],
        public BillingMode $billingMode = BillingMode::MasterPays,
        public ?CollectedTaxesPayer $collectedTaxesPayer = null,
        public ?string $externalReference = null,
        public ?string $groupName = null,
        public ?int $companyId = null,
        public ?string $notes = null,
        public ?int $salesPersonId = null,
        public ?int $marketSegmentId = null,
        public ?string $creditOverrideReason = null,
        public array $remarks = [],
    ) {}
}
