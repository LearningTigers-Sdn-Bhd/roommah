<?php

declare(strict_types=1);

namespace App\Notifications\GuestRequests;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;

/** Carries no request text: a guest may type personal details into it. */
final class GuestRequestReceivedNotification extends PropertyNotification
{
    private readonly string $path;

    public function __construct(Property $property, private readonly ?string $roomNumber)
    {
        parent::__construct(NotificationType::GuestRequestReceived, $property->id);
        $this->path = route('guest-requests.index', ['property' => $property->code], absolute: false);
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('New guest request'),
            'body' => $this->roomNumber === null
                ? __('A guest sent a request from their stay page.')
                : __('Room :room sent a request from the stay page.', ['room' => $this->roomNumber]),
            'url' => $this->path,
        ];
    }
}
