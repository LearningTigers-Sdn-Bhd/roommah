<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Features\ChannelManager;
use App\Models\Platform\Partner;
use App\Models\Property\Property;
use App\Services\AiAssistant\ChatConnections;
use App\Services\Property\PropertyNavigation;
use App\Services\Staff\PropertyOwners;
use Laravel\Pennant\Feature;

final class AdminPropertyNavigation implements PropertyNavigation
{
    public function __construct(private readonly PropertyOwners $owners, private readonly ChatConnections $chat) {}

    /** @return array<string, mixed> */
    public function for(Property $property): array
    {
        return [
            'code' => $property->code, 'name' => $property->name, 'type' => $property->type?->value,
            'status' => $property->status->value, 'city' => $property->city,
            'wentLiveAt' => $property->went_live_at?->toIso8601String(),
            'suspendedAt' => $property->suspended_at?->toIso8601String(),
            'partnerId' => $property->partner_id,
            'partner' => $property->partner_id ? Partner::query()->whereKey($property->partner_id)->value('name') : null,
            'ownerAction' => $this->owners->hasActiveOwner($property) ? null : ($this->owners->openInvitation($property) ? 'View invitation' : 'Invite owner'),
            'chatApi' => $this->chat->allowed($property),
            'channels' => Feature::for($property)->active(ChannelManager::class),
            'staffCount' => $property->memberships()->whereNull('deactivated_at')->whereHas('user', fn ($query) => $query->whereNull('deactivated_at'))->distinct()->count('user_id'),
        ];
    }
}
