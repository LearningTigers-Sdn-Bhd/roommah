<?php

declare(strict_types=1);

namespace Database\Factories\Registration;

use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Reservations\UnitGuest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegistrationCard>
 */
final class RegistrationCardFactory extends Factory
{
    protected $model = RegistrationCard::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'unit_guest_id' => UnitGuest::factory(),
            'status' => RegistrationCardStatus::Draft,
            'number' => null,
            'identity_document_id' => null,
            'terms_id' => null,
            'vehicle_plate' => null,
            'remarks' => null,
            'signed_at' => null,
            'signer_name' => null,
            'signature_sha256' => null,
            'signing_token_hash' => null,
            'signing_token_expires_at' => null,
            'signing_token_sent_at' => null,
            'void_reason' => null,
            'voided_at' => null,
            'snapshot' => null,
        ];
    }

    public function signed(): self
    {
        return $this->state(fn (): array => [
            'status' => RegistrationCardStatus::Signed,
            'signed_at' => now(),
            'signer_name' => 'Guest Signer',
        ]);
    }

    public function voided(string $reason = 'Superseded'): self
    {
        return $this->state(fn (): array => [
            'status' => RegistrationCardStatus::Void,
            'void_reason' => $reason,
            'voided_at' => now(),
        ]);
    }
}
