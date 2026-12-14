<?php

declare(strict_types=1);

namespace App\Models\Companies;

use App\Enums\Companies\CompanyUserStatus;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Companies\CompanyUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One company portal login at one property. The link carries the company identity every portal request uses.
 *
 * @property int $id
 * @property int $property_id
 * @property int $company_id
 * @property int $user_id
 * @property CompanyUserStatus $status
 * @property int|null $invited_by
 * @property string|null $token_hash
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $last_sent_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['property_id', 'company_id', 'user_id', 'status', 'invited_by', 'token_hash', 'expires_at', 'last_sent_at', 'accepted_at', 'revoked_at'])]
#[Hidden(['token_hash'])]
final class CompanyUser extends Model
{
    /** @use HasFactory<CompanyUserFactory> */
    use HasFactory;

    public const int INVITATION_HOURS = 72;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isActive(): bool
    {
        return $this->status === CompanyUserStatus::Active;
    }

    public function invitationUsable(): bool
    {
        return $this->status === CompanyUserStatus::Pending
            && $this->token_hash !== null
            && $this->expires_at !== null
            && ! $this->expires_at->isPast();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [CompanyUserStatus::Pending->value, CompanyUserStatus::Active->value]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActiveMember(Builder $query): void
    {
        $query->where('status', CompanyUserStatus::Active->value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'company_id' => 'integer',
            'user_id' => 'integer',
            'status' => CompanyUserStatus::class,
            'expires_at' => 'immutable_datetime',
            'last_sent_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
