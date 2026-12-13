<?php

declare(strict_types=1);

namespace Database\Factories\GuestRequests;

use App\Enums\GuestRequests\GuestRequestSource;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\GuestRequests\GuestRequestType;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestRequest>
 */
final class GuestRequestFactory extends Factory
{
    protected $model = GuestRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'reservation_unit_id' => null,
            'room_id' => Room::factory(),
            'type' => GuestRequestType::Housekeeping,
            'source' => GuestRequestSource::InPerson,
            'details' => 'Extra towels requested',
            'status' => GuestRequestStatus::Open,
            'assigned_to' => null,
            'assigned_at' => null,
            'started_at' => null,
            'opened_at' => now(),
            'opened_business_date' => now()->toDateString(),
            'opened_by' => null,
            'resolved_at' => null,
            'resolved_business_date' => null,
            'resolved_by' => null,
            'cancelled_at' => null,
            'cancelled_by' => null,
            'resolution_note' => null,
            'external_reference' => null,
        ];
    }
}
