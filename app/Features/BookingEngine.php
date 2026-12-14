<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Lets a property take online bookings on its microsite or API. Off until an admin turns it on. A booking already made
 * keeps working when it goes off, because the Manage booking page reads its own token.
 */
#[Name('booking-engine')]
final class BookingEngine
{
    public function resolve(Property $property): bool
    {
        return false;
    }
}
