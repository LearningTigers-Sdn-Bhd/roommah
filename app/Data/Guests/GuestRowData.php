<?php

declare(strict_types=1);

namespace App\Data\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\Tag;
use App\Services\Guests\CountryOptions;
use Illuminate\Support\Arr;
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
        public ?string $nationalityCode,
        public ?string $nationalityName,
        public bool $isVip,
        public bool $isBlacklisted,
        public bool $isAnonymized,
        public array $tags,
        public string $createdAt,
        public int $stays,
        public ?string $spend,
        public ?string $lastVisit,
        public bool $inHouse,
        public ?string $source,
    ) {}

    public static function fromModel(Guest $guest, ?CountryOptions $countries = null): self
    {
        $countries ??= new CountryOptions;
        // Stay figures are only joined for staff who may view reservations.
        $figures = $guest->getAttributes();

        return new self(
            id: $guest->id,
            fullName: $guest->full_name,
            email: $guest->email,
            phone: $guest->phone,
            nationalityCode: $guest->nationality_code,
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
            stays: (int) Arr::get($figures, 'stays'),
            spend: (Arr::get($figures, 'spend')) === null ? null : (string) (Arr::get($figures, 'spend')),
            lastVisit: (Arr::get($figures, 'last_visit')) === null ? null : (string) (Arr::get($figures, 'last_visit')),
            inHouse: (bool) (Arr::get($figures, 'in_house')),
            source: (Arr::get($figures, 'latest_source')) === null ? null : (string) (Arr::get($figures, 'latest_source')),
        );
    }
}
