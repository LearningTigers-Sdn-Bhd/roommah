<?php

declare(strict_types=1);

namespace App\Services\AiAssistant;

use App\Ai\AssistantContext;
use App\Enums\AiAssistant\AiPlace;
use App\Enums\AiAssistant\AiScope;
use App\Enums\Property\PropertyStatus;
use App\Features\AiAssistant;
use App\Models\AiAssistant\AiConnection;
use App\Models\AiAssistant\PropertyAiCredential;
use App\Models\AiAssistant\PropertyAiScope;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Services\SelfCheckIn\StayAccess;
use Laravel\Pennant\Feature;

final class AssistantAccess
{
    public const string UNAVAILABLE = 'The assistant cannot access that information. Please ask the front desk.';

    public function __construct(private readonly StayAccess $stayAccess) {}

    /** @return array{property: Property, stay: ?ReservationUnit}|null */
    public function check(AssistantContext $context, ?AiScope $capability = null): ?array
    {
        $property = Property::query()->whereKey($context->propertyId)->where('status', PropertyStatus::Live)->first();
        $place = $context->place === AiPlace::Api ? AiScope::Api : AiScope::Concierge;
        if ($property === null || ! $this->available($property, $place)
            || ($capability !== null && ! $this->scopeEnabled($property, $capability))) {
            return null;
        }

        if ($context->place === AiPlace::Api) {
            $active = AiConnection::query()->where('property_id', $property->id)->whereKey($context->connectionId)
                ->whereNull('revoked_at')->exists();

            return $active ? ['property' => $property, 'stay' => null] : null;
        }

        if ($context->grantId === null) {
            return $this->stayAccess->enabled($property) ? ['property' => $property, 'stay' => null] : null;
        }

        $stay = $this->stayAccess->resolve($property, $context->grantId);

        return $stay !== null && $stay->id === $context->stayId ? ['property' => $property, 'stay' => $stay] : null;
    }

    public function available(Property $property, AiScope $place): bool
    {
        return Feature::for($property)->active(AiAssistant::class)
            && $this->scopeEnabled($property, $place)
            && PropertyAiCredential::query()->where('property_id', $property->id)->exists();
    }

    public function scopeEnabled(Property $property, AiScope $scope): bool
    {
        return PropertyAiScope::query()->where('property_id', $property->id)->where('scope', $scope)
            ->where('allowed', true)->when($scope !== AiScope::Api, static fn ($query) => $query->where('enabled', true))->exists();
    }
}
