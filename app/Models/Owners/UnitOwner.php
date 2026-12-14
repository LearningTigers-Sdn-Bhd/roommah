<?php

declare(strict_types=1);

namespace App\Models\Owners;

use App\Enums\Guests\Gender;
use App\Enums\Owners\UnitOwnerKind;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Owners\UnitOwnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A person or company that owns one or more units at one property. Archived, never deleted.
 *
 * @property int $id
 * @property int $property_id
 * @property UnitOwnerKind $kind
 * @property string $name
 * @property string|null $identity_number
 * @property Gender|null $gender
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $notes
 * @property string|null $registration_number
 * @property string|null $pic_name
 * @property string|null $pic_identity_number
 * @property Gender|null $pic_gender
 * @property string|null $pic_phone
 * @property string|null $pic_email
 * @property CarbonImmutable|null $archived_at
 */
#[Fillable([
    'kind', 'name', 'identity_number', 'gender', 'phone', 'email', 'address', 'notes',
    'registration_number', 'pic_name', 'pic_identity_number', 'pic_gender', 'pic_phone', 'pic_email',
])]
final class UnitOwner extends Model
{
    /** @use HasFactory<UnitOwnerFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany<RoomOwnerContract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(RoomOwnerContract::class);
    }

    /**
     * @return HasMany<UnitOwnerUser, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(UnitOwnerUser::class);
    }

    /**
     * @return HasOne<UnitOwnerUser, $this>
     */
    public function openLink(): HasOne
    {
        return $this->hasOne(UnitOwnerUser::class)->open();
    }

    /**
     * @return HasOne<UnitOwnerBankAccount, $this>
     */
    public function bankAccount(): HasOne
    {
        return $this->hasOne(UnitOwnerBankAccount::class);
    }

    /**
     * @param  Builder<UnitOwner>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'kind' => UnitOwnerKind::class,
            'identity_number' => 'encrypted',
            'pic_identity_number' => 'encrypted',
            'gender' => Gender::class,
            'pic_gender' => Gender::class,
            'archived_at' => 'immutable_datetime',
        ];
    }
}
