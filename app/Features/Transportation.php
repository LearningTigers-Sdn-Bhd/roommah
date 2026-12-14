<?php

declare(strict_types=1);

namespace App\Features;

use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use Laravel\Pennant\Attributes\Name;
use Laravel\Pennant\Feature;

/**
 * Unlocks the Transportation module. The stored value lists the modes the property uses: `["boat"]`, `["road"]` or
 * both. While no mode is on, every Transportation staff route of the property answers 404. Turning a mode off keeps
 * all its data.
 */
#[Name('transportation')]
final class Transportation
{
    /**
     * Off until a platform admin turns it on.
     */
    public function resolve(Property $property): bool
    {
        return false;
    }

    /**
     * The modes the property may use. Empty while the feature is off.
     *
     * @return list<TransportMode>
     */
    public static function modes(Property $property): array
    {
        $value = Feature::for($property)->value(self::class);

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            TransportMode::cases(),
            static fn (TransportMode $mode): bool => in_array($mode->value, $value, true),
        ));
    }

    public static function allows(Property $property, TransportMode $mode): bool
    {
        return in_array($mode, self::modes($property), true);
    }
}
