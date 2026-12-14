<?php

declare(strict_types=1);

namespace App\Data\Facilities;

use App\Enums\Facilities\FacilityBookedBy;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilitySlotCrew;

final readonly class ActivitySlotData
{
    public int $facilityId;

    public string $facility;

    public string $startsAt;

    public string $endsAt;

    public int $capacity;

    public FacilityBookedBy $bookedBy;

    public string $unit;

    public bool $needsGuide;

    public bool $needsBoat;

    public ?int $guideId;

    public ?int $boatmanId;

    public ?int $boatId;

    public function __construct(
        Facility $facility,
        public string $date,
        string $startsAt,
        string $endsAt,
        public bool $isSession,
        public int $booked,
        public int $bookings,
        ?FacilitySlotCrew $crew,
    ) {
        $this->facilityId = $facility->id;
        $this->facility = $facility->name;
        $this->startsAt = substr($startsAt, 0, 5);
        $this->endsAt = substr($endsAt, 0, 5);
        $this->capacity = $facility->capacity;
        $this->bookedBy = $facility->booked_by;
        $this->unit = $facility->booked_by->unit($facility->capacity);
        $this->needsGuide = $facility->needs_guide;
        $this->needsBoat = $facility->needs_boat;
        $this->guideId = $crew?->facility_guide_id;
        $this->boatmanId = $crew?->facility_boatman_id;
        $this->boatId = $crew?->facility_boat_id;
    }
}
