<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use App\Enums\Reservations\ArrivalImportOutcome;

final readonly class ArrivalImportRowData
{
    /**
     * @param  list<string>  $problems
     * @param  list<string>  $dependencies
     */
    public function __construct(
        public int $line,
        public string $resNo,
        public string $groupNo,
        public string $guest,
        public ?string $room,
        public ?string $roomType,
        public ?string $arrival,
        public ?string $arrivalTime,
        public ?string $departure,
        public ?string $departureTime,
        public int $adults,
        public int $children,
        public ?string $total,
        public ?string $deposit,
        public ?string $company,
        public ?string $source,
        public ?string $boatIn,
        public ?string $boatOut,
        public ?string $notes,
        public ?string $status,
        public ArrivalImportOutcome $outcome,
        public array $problems,
        public array $dependencies,
        public ?int $roomTypeId,
        public ?int $roomId,
        public ?int $ratePlanId,
        public ?int $companyId,
        public ?int $bookingSourceId,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'line' => $this->line,
            'res_no' => $this->resNo,
            'group_no' => $this->groupNo,
            'guest' => $this->guest,
            'room' => $this->room,
            'room_type' => $this->roomType,
            'arrival' => $this->arrival,
            'arrival_time' => $this->arrivalTime,
            'departure' => $this->departure,
            'departure_time' => $this->departureTime,
            'adults' => $this->adults,
            'children' => $this->children,
            'total' => $this->total,
            'deposit' => $this->deposit,
            'company' => $this->company,
            'source' => $this->source,
            'boat_in' => $this->boatIn,
            'boat_out' => $this->boatOut,
            'notes' => $this->notes,
            'status' => $this->status,
            'outcome' => $this->outcome->value,
            'outcome_label' => $this->outcome->label(),
            'problems' => $this->problems,
            'dependencies' => $this->dependencies,
            'room_type_id' => $this->roomTypeId,
            'room_id' => $this->roomId,
            'rate_plan_id' => $this->ratePlanId,
            'company_id' => $this->companyId,
            'booking_source_id' => $this->bookingSourceId,
        ];
    }
}
