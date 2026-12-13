<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Models\Property\Property;

/**
 * Determines which visibilities a property may choose for each registration card field.
 */
final class RegistrationCardFieldRules
{
    public function nationalityIsNeededForTax(Property $property): bool
    {
        return $property->taxes()
            ->where('enabled', true)
            ->where('foreign_guests_only', true)
            ->exists();
    }

    /**
     * @return list<FieldVisibility>
     */
    public function allowedFor(Property $property, RegistrationCardField $field, ?bool $nationalityNeeded = null): array
    {
        $allowed = $field->allowedVisibilities();

        if ($field === RegistrationCardField::Nationality && ($nationalityNeeded ?? $this->nationalityIsNeededForTax($property))) {
            return array_values(array_filter(
                $allowed,
                static fn (FieldVisibility $visibility): bool => $visibility !== FieldVisibility::Hidden,
            ));
        }

        return $allowed;
    }

    public function noteFor(Property $property, RegistrationCardField $field, ?bool $nationalityNeeded = null): ?string
    {
        return match (true) {
            $field === RegistrationCardField::FullName => (string) __('Every card needs the guest name.'),
            $field === RegistrationCardField::MarketingConsent => (string) __('Consent is always the guest\'s choice.'),
            $field === RegistrationCardField::Nationality && ($nationalityNeeded ?? $this->nationalityIsNeededForTax($property)) => (string) __('A tax for foreign guests only is on, so nationality stays on the card.'),
            default => null,
        };
    }
}
