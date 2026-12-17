<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Enums\Property\PropertyStatus;
use App\Models\Platform\Partner;
use App\Models\Platform\SupportAccessSession;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Platform\AdminTwoFactor;
use App\Services\Platform\PartnerAccess;
use App\Support\SupportViewer;
use Illuminate\Database\Eloquent\Builder;

final class SupportAccess
{
    public const string SESSION_KEY = 'supportAccessId';

    public const string ATTRIBUTE = SupportViewer::ATTRIBUTE;

    public function __construct(
        private readonly PartnerAccess $partners,
        private readonly AdminTwoFactor $twoFactor,
    ) {}

    public function mayView(User $actor, Property $property): bool
    {
        return $actor->isPlatformAdmin() || $this->partners->mayAccess($actor, $property->partner_id);
    }

    public function isAllowed(User $actor, Property $property): bool
    {
        return (! $this->twoFactor->isRequired() || $actor->two_factor_confirmed_at !== null)
            && $property->status !== PropertyStatus::Suspended
            && $this->mayView($actor, $property)
            && ($actor->isPlatformAdmin() || $property->settings?->allow_support_access === true);
    }

    /** The platform stays behind its team name. A partner is an outside business, so the hotel sees which one. */
    public function hotelName(User $actor): string
    {
        $partner = $actor->isPlatformAdmin() ? null : Partner::query()->where('user_id', $actor->id)->value('name');

        return is_string($partner) ? $partner : SupportViewer::HOTEL_NAME;
    }

    /** @return Builder<User> */
    public function availableStaff(Property $property, User $actor): Builder
    {
        return User::query()->where('is_admin', false)->where('is_unit_owner', false)
            ->whereNull('deactivated_at')->whereNotNull('email_verified_at')->whereKeyNot($actor->id)
            ->whereHas('memberships', static fn (Builder $memberships) => $memberships
                ->where('property_id', $property->id)->whereNull('deactivated_at'));
    }

    public function openSession(int $id, User $actor): ?SupportAccessSession
    {
        return SupportAccessSession::query()->whereKey($id)->where('actor_id', $actor->id)->whereNull('ended_at')->first();
    }
}
