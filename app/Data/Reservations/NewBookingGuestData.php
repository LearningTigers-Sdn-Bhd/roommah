<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use App\Data\Guests\IdentityDocumentInputData;

final readonly class NewBookingGuestData
{
    /**
     * @param  array<string, mixed>  $profile
     */
    public function __construct(
        public ?int $guestId = null,
        public array $profile = [],
        public bool $updateProfile = false,
        public ?int $unitIndex = null,
        public ?IdentityDocumentInputData $identity = null,
    ) {}
}
