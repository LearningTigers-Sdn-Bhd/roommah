<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Enums\Platform\PartnerStatus;
use App\Models\Property\Property;
use App\Models\User;
use Database\Factories\Platform\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $name
 * @property PartnerStatus $status
 * @property int|null $user_id
 * @property-read User|null $user
 * @property-read PartnerInvitation|null $invitation
 * @property-read int|null $properties_count
 */
#[Fillable(['name', 'status', 'user_id'])]
final class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Property, $this> */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    /** @return HasOne<PartnerInvitation, $this> */
    public function invitation(): HasOne
    {
        return $this->hasOne(PartnerInvitation::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => PartnerStatus::class, 'user_id' => 'integer'];
    }
}
