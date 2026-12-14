<?php

declare(strict_types=1);

namespace App\Models\Owners;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Owners\UnitOwnerUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One invitation of a unit owner to a login, and its outcome. A new email has no user until it activates.
 *
 * @property int $id
 * @property int $property_id
 * @property int $unit_owner_id
 * @property int|null $user_id
 * @property string $email
 * @property UnitOwnerLinkStatus $status
 * @property string|null $token_hash
 * @property CarbonImmutable|null $expires_at
 * @property int|null $invited_by
 * @property CarbonImmutable|null $last_sent_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['property_id', 'unit_owner_id', 'user_id', 'email', 'status', 'token_hash', 'expires_at', 'invited_by', 'last_sent_at', 'accepted_at', 'revoked_at'])]
#[Hidden(['token_hash'])]
final class UnitOwnerUser extends Model
{
    /** @use HasFactory<UnitOwnerUserFactory> */
    use HasFactory;

    public const int VALID_HOURS = 72;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<UnitOwner, $this>
     */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<UnitOwnerUser>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', '!=', UnitOwnerLinkStatus::Revoked->value);
    }

    public function isUsable(): bool
    {
        return $this->status === UnitOwnerLinkStatus::Pending
            && $this->token_hash !== null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'unit_owner_id' => 'integer',
            'user_id' => 'integer',
            'status' => UnitOwnerLinkStatus::class,
            'expires_at' => 'immutable_datetime',
            'last_sent_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
