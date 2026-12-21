<?php

declare(strict_types=1);

namespace App\Notifications\Housekeeping;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;

/**
 * Carries room numbers only, never guest details.
 */
final class HousekeepingRoomsNotification extends PropertyNotification
{
    private readonly string $path;

    /**
     * @param  list<string>  $roomNumbers
     */
    public function __construct(NotificationType $type, Property $property, private readonly array $roomNumbers)
    {
        parent::__construct($type, $property->id);
        $this->path = route('housekeeping.index', ['property' => $property->code], absolute: false);
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->type->label(),
            'body' => trans_choice('Room :rooms|Rooms :rooms', count($this->roomNumbers), ['rooms' => implode(', ', $this->roomNumbers)]),
            'url' => $this->path,
        ];
    }
}
