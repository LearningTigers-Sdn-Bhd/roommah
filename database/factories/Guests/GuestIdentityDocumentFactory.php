<?php

declare(strict_types=1);

namespace Database\Factories\Guests;

use App\Enums\Guests\IdentityDocumentType;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Services\Guests\IdentityNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestIdentityDocument>
 */
final class GuestIdentityDocumentFactory extends Factory
{
    protected $model = GuestIdentityDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'guest_id' => Guest::factory(),
            'type' => IdentityDocumentType::MyKad,
            'number' => '900101'.fake()->numerify('######'),
            'issuing_country_code' => 'MY',
            'expires_on' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (GuestIdentityDocument $document): void {
            $guestId = $document->getAttribute('guest_id');
            $propertyId = $document->getAttribute('property_id');

            if ($propertyId === null && is_numeric($guestId)) {
                $propertyId = (int) Guest::query()->whereKey((int) $guestId)->value('property_id');
                $document->property_id = $propertyId;
            }

            $identityNumber = new IdentityNumber;
            $normalized = $identityNumber->normalize($document->number);
            $document->number = $normalized;

            if (is_numeric($propertyId)) {
                $document->number_hmac = $identityNumber->hmac((int) $propertyId, $normalized);
            }
        });
    }
}
