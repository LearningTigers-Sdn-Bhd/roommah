<?php

declare(strict_types=1);

namespace App\Data\Property;

use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Models\Property\Property;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AdminPropertyDetailData extends Data
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?PropertyType $type,
        public PropertyStatus $status,
        public ?string $address_line1,
        public ?string $address_line2,
        public ?string $city,
        public ?string $state_code,
        public ?string $postal_code,
        public ?string $country_code,
        public ?string $contact_email,
        public ?string $contact_phone,
        public ?string $legal_name,
        public ?string $registration_number,
        public ?string $tin,
        public ?string $about,
        public ?string $onboarding_started_at,
        public ?string $went_live_at,
        public ?string $suspended_at,
        public string $created_at,
    ) {}

    public static function fromProperty(Property $property): self
    {
        return new self(
            id: $property->id,
            code: $property->code,
            name: $property->name,
            type: $property->type,
            status: $property->status,
            address_line1: $property->address_line1,
            address_line2: $property->address_line2,
            city: $property->city,
            state_code: $property->state_code,
            postal_code: $property->postal_code,
            country_code: $property->country_code,
            contact_email: $property->contact_email,
            contact_phone: $property->contact_phone,
            legal_name: $property->legal_name,
            registration_number: $property->registration_number,
            tin: $property->tin,
            about: $property->about,
            onboarding_started_at: $property->onboarding_started_at?->toIso8601String(),
            went_live_at: $property->went_live_at?->toIso8601String(),
            suspended_at: $property->suspended_at?->toIso8601String(),
            created_at: $property->created_at?->toIso8601String() ?? '',
        );
    }
}
