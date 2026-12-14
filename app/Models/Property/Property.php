<?php

declare(strict_types=1);

namespace App\Models\Property;

use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Guests\Guest;
use App\Models\Guests\Tag;
use App\Models\Notifications\PropertyNotificationSetting;
use App\Models\Platform\Amenity;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationView;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomType;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use Carbon\CarbonImmutable;
use Database\Factories\Property\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property string $code
 * @property int|null $property_group_id
 * @property string|null $document_prefix
 * @property string $name
 * @property PropertyType|null $type
 * @property PropertyStatus $status
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $city
 * @property string|null $state_code
 * @property string|null $postal_code
 * @property string|null $country_code
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $legal_name
 * @property string|null $registration_number
 * @property string|null $tin
 * @property string|null $about
 * @property CarbonImmutable|null $onboarding_started_at
 * @property CarbonImmutable|null $went_live_at
 * @property CarbonImmutable|null $suspended_at
 * @property PropertyStatus|null $suspended_from_status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read PropertySetting|null $settings
 */
#[Fillable([
    'name',
    'type',
    'address_line1',
    'address_line2',
    'city',
    'state_code',
    'postal_code',
    'country_code',
    'contact_email',
    'contact_phone',
    'legal_name',
    'registration_number',
    'tin',
    'about',
])]
final class Property extends Model implements HasMedia
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory, InteractsWithMedia;

    public const string CODE_PREFIX = 'RH';

    public const string LOGO = 'logo';

    public const string PHOTOS = 'photos';

    public const int PHOTO_LIMIT = 20;

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $column = $field ?? $this->getRouteKeyName();

        if ($column === 'code' && is_string($value)) {
            $value = Str::upper(trim($value));
        }

        return $this->where($column, $value)->first();
    }

    public function registerMediaCollections(): void
    {
        $disk = (string) config('media-library.disk_name', 'local');

        $this->addMediaCollection(self::LOGO)
            ->singleFile()
            ->useDisk($disk);

        $this->addMediaCollection(self::PHOTOS)
            ->useDisk($disk);
    }

    /** @return HasMany<PropertyNotificationSetting, $this> */
    public function notificationSettings(): HasMany
    {
        return $this->hasMany(PropertyNotificationSetting::class);
    }

    /** @return HasOne<PropertySetting, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(PropertySetting::class);
    }

    /** @return HasMany<PropertyAgeGroup, $this> */
    public function ageGroups(): HasMany
    {
        return $this->hasMany(PropertyAgeGroup::class)->orderBy('min_age');
    }

    /** @return HasMany<TransactionCode, $this> */
    public function transactionCodes(): HasMany
    {
        return $this->hasMany(TransactionCode::class);
    }

    /** @return HasMany<ChargeItem, $this> */
    public function chargeItems(): HasMany
    {
        return $this->hasMany(ChargeItem::class);
    }

    /** @return HasMany<Tax, $this> */
    public function taxes(): HasMany
    {
        return $this->hasMany(Tax::class);
    }

    /** @return HasMany<PaymentMethod, $this> */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class);
    }

    /** @return HasMany<Discount, $this> */
    public function discounts(): HasMany
    {
        return $this->hasMany(Discount::class);
    }

    /** @return HasMany<PropertyBankAccount, $this> */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(PropertyBankAccount::class);
    }

    /** @return HasMany<RoomRevenuePolicy, $this> */
    public function roomRevenuePolicies(): HasMany
    {
        return $this->hasMany(RoomRevenuePolicy::class);
    }

    /** @return HasMany<PropertyLicence, $this> */
    public function licences(): HasMany
    {
        return $this->hasMany(PropertyLicence::class)->orderBy('position');
    }

    /** @return BelongsToMany<Amenity, $this> */
    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'property_amenities');
    }

    /** @return HasMany<RoomType, $this> */
    public function roomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class);
    }

    /** @return HasMany<RoomGroup, $this> */
    public function roomGroups(): HasMany
    {
        return $this->hasMany(RoomGroup::class);
    }

    /** @return HasMany<Room, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /** @return HasMany<RoomBlock, $this> */
    public function roomBlocks(): HasMany
    {
        return $this->hasMany(RoomBlock::class);
    }

    /** @return HasMany<PropertyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(PropertyMembership::class);
    }

    /** @return HasMany<Role, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    /** @return HasMany<StaffInvitation, $this> */
    public function staffInvitations(): HasMany
    {
        return $this->hasMany(StaffInvitation::class);
    }

    /** @return HasMany<BusinessDate, $this> */
    public function businessDates(): HasMany
    {
        return $this->hasMany(BusinessDate::class);
    }

    /** @return HasOne<ChannelProperty, $this> */
    public function channelProperty(): HasOne
    {
        return $this->hasOne(ChannelProperty::class);
    }

    /** @return HasMany<ChannelConnection, $this> */
    public function channelConnections(): HasMany
    {
        return $this->hasMany(ChannelConnection::class);
    }

    /** @return HasMany<RatePlan, $this> */
    public function ratePlans(): HasMany
    {
        return $this->hasMany(RatePlan::class);
    }

    /** @return HasMany<Guest, $this> */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<ReservationView, $this> */
    public function reservationViews(): HasMany
    {
        return $this->hasMany(ReservationView::class);
    }

    /** @return HasMany<Tag, $this> */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_group_id' => 'integer',
            'type' => PropertyType::class,
            'status' => PropertyStatus::class,
            'suspended_from_status' => PropertyStatus::class,
            'onboarding_started_at' => 'immutable_datetime',
            'went_live_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
        ];
    }
}
