<?php

declare(strict_types=1);

namespace App\Notifications\GuestRequests;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Operational notification sent to an assigned staff member.
 * Privacy guarantee: carries only operational identifiers (request id, type, room number), never guest contacts or prices.
 */
final class GuestRequestAssignedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $propertyId,
        public readonly int $guestRequestId,
        public readonly string $type,
        public readonly ?string $roomNumber,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'property_id' => $this->propertyId,
            'guest_request_id' => $this->guestRequestId,
            'type' => $this->type,
            'room_number' => $this->roomNumber,
            'message' => $this->roomNumber !== null
                ? __('Guest request assigned for room :room.', ['room' => $this->roomNumber])
                : __('Guest request assigned.'),
        ];
    }
}
