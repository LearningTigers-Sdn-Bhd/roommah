<?php

declare(strict_types=1);

namespace App\Data\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\Tag;
use App\Services\Guests\CountryOptions;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of the guest list. Expects the `tags` relation to be loaded.
 */
#[TypeScript]
final class GuestRowData extends Data
{
    /**
     * @param  list<string>  $tags
     */
    public function __construct(
        public int $id,
        public string $fullName,
        public ?string $email,
        public ?string $phone,
        public ?string $nationalityName,
        public bool $isVip,
        public bool $isBlacklisted,
        public bool $isAnonymized,
        public array $tags,
        public string $createdAt,
    ) {}

    public static function fromModel(Guest $guest, ?CountryOptions $countries = null): self
    {
        $countries ??= new CountryOptions;

        return new self(
            id: $guest->id,
            fullName: $guest->full_name,
            email: $guest->email,
            phone: $guest->phone,
            nationalityName: $countries->name($guest->nationality_code),
            isVip: $guest->is_vip,
            isBlacklisted: $guest->blacklisted_at !== null,
            isAnonymized: $guest->anonymized_at !== null,
            tags: array_values(
                $guest->tags
                    ->map(static fn (Tag $tag): string => $tag->name)
                    ->sortBy(static fn (string $name): string => mb_strtolower($name))
                    ->all(),
            ),
            createdAt: $guest->created_at?->toDateString() ?? '',
        );
    }
}
