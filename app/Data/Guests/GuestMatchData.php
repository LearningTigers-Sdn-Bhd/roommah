<?php

declare(strict_types=1);

namespace App\Data\Guests;

use App\Enums\Guests\GuestMatchReason;
use App\Models\Guests\Guest;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A suggested duplicate guest with human-readable match reasons.
 */
#[TypeScript]
final class GuestMatchData extends Data
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public int $id,
        public string $fullName,
        public ?string $email,
        public ?string $phone,
        public bool $isVip,
        public bool $isBlacklisted,
        public array $reasons,
        public bool $isStrong,
        public GuestProfileData $profile,
    ) {}

    /**
     * @param  array{guest: Guest, reasons: list<GuestMatchReason>}  $match
     */
    public static function fromMatch(array $match): self
    {
        $guest = $match['guest'];

        return new self(
            id: $guest->id,
            fullName: $guest->full_name,
            email: $guest->email,
            phone: $guest->phone,
            isVip: $guest->is_vip,
            isBlacklisted: $guest->blacklisted_at !== null,
            reasons: array_map(static fn (GuestMatchReason $reason): string => $reason->label(), $match['reasons']),
            isStrong: array_any($match['reasons'], static fn (GuestMatchReason $reason): bool => $reason->isStrong()),
            profile: GuestProfileData::fromModel($guest),
        );
    }
}
