<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Notifications\PropertyDatabaseNotification;
use App\Models\Notifications\UserNotificationPreference;
use App\Models\Platform\Partner;
use App\Models\Staff\PropertyMembership;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property CarbonImmutable|null $initial_password_expires_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property CarbonImmutable|null $deactivated_at
 * @property bool $email_device_check
 * @property bool $is_admin
 * @property bool $is_unit_owner
 * @property bool $is_company_user
 * @property int|null $last_property_id
 * @property int|null $last_property_group_id
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'is_company_user'])]
#[Hidden(['password', 'initial_password_expires_at', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Column defaults, so a model built in memory still answers without a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_company_user' => false,
        'last_property_id' => null,
        'last_property_group_id' => null,
        'is_admin' => false,
        'email_device_check' => true,
        'initial_password_expires_at' => null,
    ];

    /**
     * @return HasMany<PropertyMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(PropertyMembership::class);
    }

    /**
     * @return HasOne<Partner, $this>
     */
    public function partner(): HasOne
    {
        return $this->hasOne(Partner::class);
    }

    /**
     * @return HasMany<UserNotificationPreference, $this>
     */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    /**
     * @return MorphMany<PropertyDatabaseNotification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(PropertyDatabaseNotification::class, 'notifiable')->latest();
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    public function isPlatformAdmin(): bool
    {
        return $this->is_admin && ! $this->isDeactivated();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
            'initial_password_expires_at' => 'immutable_datetime',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'deactivated_at' => 'immutable_datetime',
            'email_device_check' => 'boolean',
            'is_admin' => 'boolean',
            'is_unit_owner' => 'boolean',
            'is_company_user' => 'boolean',
        ];
    }
}
