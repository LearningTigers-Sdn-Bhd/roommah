<?php

declare(strict_types=1);

namespace App\Models\Staff;

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property string $guard_name
 * @property DefaultRoleEnum|null $default_role
 * @property-read Property $property
 */
final class Role extends SpatieRole
{
    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function isOwner(): bool
    {
        return $this->default_role === DefaultRoleEnum::Owner;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'default_role' => DefaultRoleEnum::class,
        ];
    }
}
