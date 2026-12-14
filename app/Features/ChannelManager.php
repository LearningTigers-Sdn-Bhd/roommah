<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;

/**
 * Lets a property sell its rooms on the OTAs through Channex. While off, every channel route answers 404 and nothing is
 * sent or received. Turning it on sends nothing by itself: the first structure sync starts the conversation.
 */
#[Name('channel-manager')]
final class ChannelManager
{
    /**
     * Off until a platform admin turns it on for the property.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }
}
