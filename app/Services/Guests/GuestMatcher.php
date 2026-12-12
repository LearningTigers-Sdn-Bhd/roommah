<?php

declare(strict_types=1);

namespace App\Services\Guests;

use App\Enums\Guests\GuestMatchReason;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Builder;
use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Finds guests of one property that may be the same person as the details given.
 * Suggests only — never merges automatically, never blocks saving, and excludes merged/anonymized guests.
 */
final class GuestMatcher
{
    public const int LIMIT = 10;

    public function __construct(
        private GuestName $guestName,
        private IdentityNumber $identityNumber,
    ) {}

    /**
     * Strong matches come first, then more reasons, then alphabetical name.
     *
     * @param  list<string>  $idNumbers  Only used when `$includeIdNumbers` is true.
     * @param  bool  $includeIdNumbers  Only for staff with `guests.view-documents`.
     * @return list<array{guest: Guest, reasons: list<GuestMatchReason>}>
     */
    public function find(
        Property $property,
        ?string $name = null,
        ?string $email = null,
        ?string $phone = null,
        ?string $dateOfBirth = null,
        array $idNumbers = [],
        bool $includeIdNumbers = false,
        ?int $excludeGuestId = null,
    ): array {
        $nameKey = is_string($name) && trim($name) !== '' ? $this->guestName->key($name) : null;
        $normalizedEmail = is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email)) : null;
        $normalizedPhone = $this->normalizePhone($phone, $property);
        $normalizedIds = $includeIdNumbers ? $this->normalizeIdNumbers($idNumbers) : [];
        $idMatchedGuestIds = $normalizedIds === [] ? [] : $this->guestIdsWithNumbers($property->id, $normalizedIds);

        if ($nameKey === null && $normalizedEmail === null && $normalizedPhone === null && $idMatchedGuestIds === []) {
            return [];
        }

        $candidates = Guest::query()
            ->where('guests.property_id', $property->id)
            ->notMerged()
            ->whereNull('guests.anonymized_at')
            ->when($excludeGuestId !== null, static fn (Builder $q) => $q->where('guests.id', '!=', $excludeGuestId))
            ->where(static function (Builder $q) use ($nameKey, $normalizedEmail, $normalizedPhone, $idMatchedGuestIds): void {
                $q->when($nameKey !== null, static fn (Builder $inner) => $inner->orWhere('guests.name_key', $nameKey))
                    ->when($normalizedEmail !== null, static fn (Builder $inner) => $inner->orWhereRaw('lower(guests.email) = ?', [$normalizedEmail]))
                    ->when($normalizedPhone !== null, static fn (Builder $inner) => $inner->orWhere('guests.phone', $normalizedPhone))
                    ->when($idMatchedGuestIds !== [], static fn (Builder $inner) => $inner->orWhereIn('guests.id', $idMatchedGuestIds));
            })
            ->get();

        $matches = [];

        foreach ($candidates as $guest) {
            $reasons = array_values(array_filter([
                $normalizedPhone !== null && $guest->phone === $normalizedPhone ? GuestMatchReason::Phone : null,
                $normalizedEmail !== null && $guest->email !== null && mb_strtolower(trim($guest->email)) === $normalizedEmail ? GuestMatchReason::Email : null,
                in_array($guest->id, $idMatchedGuestIds, true) ? GuestMatchReason::IdNumber : null,
                $this->nameReason($guest, $nameKey, $dateOfBirth),
            ]));

            if ($reasons !== []) {
                $matches[] = ['guest' => $guest, 'reasons' => $reasons];
            }
        }

        return $this->rank($matches);
    }

    /**
     * Possible duplicates of an existing guest from its own details and (when permitted) ID numbers.
     *
     * @return list<array{guest: Guest, reasons: list<GuestMatchReason>}>
     */
    public function forGuest(Guest $guest, bool $includeIdNumbers = false): array
    {
        if ($guest->merged_into_id !== null || $guest->anonymized_at !== null) {
            return [];
        }

        $guest->loadMissing('property');

        $idNumbers = $includeIdNumbers
            ? array_values($guest->documents->map(static fn (GuestIdentityDocument $doc): string => $doc->number)->all())
            : [];

        return $this->find(
            property: $guest->property,
            name: $guest->full_name,
            email: $guest->email,
            phone: $guest->phone,
            dateOfBirth: $guest->date_of_birth?->toDateString(),
            idNumbers: $idNumbers,
            includeIdNumbers: $includeIdNumbers,
            excludeGuestId: $guest->id,
        );
    }

    public function normalizePhone(?string $phone, Property $property): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        try {
            return (new PhoneNumber($phone, $property->country_code ?? 'MY'))->formatE164();
        } catch (Throwable) {
            return null;
        }
    }

    private function nameReason(Guest $guest, ?string $nameKey, ?string $dateOfBirth): ?GuestMatchReason
    {
        if ($nameKey === null || $guest->name_key !== $nameKey) {
            return null;
        }

        return $dateOfBirth !== null && $guest->date_of_birth?->toDateString() === $dateOfBirth
            ? GuestMatchReason::NameAndBirthDate
            : GuestMatchReason::Name;
    }

    /**
     * @param  list<GuestMatchReason>  $reasons
     */
    private function strongCount(array $reasons): int
    {
        return count(array_filter($reasons, static fn (GuestMatchReason $reason): bool => $reason->isStrong()));
    }

    /**
     * @param  list<string>  $idNumbers
     * @return list<string>
     */
    private function normalizeIdNumbers(array $idNumbers): array
    {
        return array_values(array_filter(
            array_unique(array_map(fn (string $number): string => $this->identityNumber->normalize($number), $idNumbers)),
            static fn (string $number): bool => strlen($number) >= 4,
        ));
    }

    /**
     * @param  list<string>  $idNumbers
     * @return list<int>
     */
    private function guestIdsWithNumbers(int $propertyId, array $idNumbers): array
    {
        $hmacs = array_map(fn (string $number): string => $this->identityNumber->hmac($propertyId, $number), $idNumbers);

        /** @var list<int> $ids */
        $ids = GuestIdentityDocument::query()
            ->where('property_id', $propertyId)
            ->whereIn('number_hmac', $hmacs)
            ->distinct()
            ->pluck('guest_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return $ids;
    }

    /**
     * @param  list<array{guest: Guest, reasons: list<GuestMatchReason>}>  $matches
     * @return list<array{guest: Guest, reasons: list<GuestMatchReason>}>
     */
    private function rank(array $matches): array
    {
        usort($matches, fn (array $a, array $b): int => [
            $this->strongCount($b['reasons']),
            count($b['reasons']),
            $a['guest']->full_name,
            $a['guest']->id,
        ] <=> [
            $this->strongCount($a['reasons']),
            count($a['reasons']),
            $b['guest']->full_name,
            $b['guest']->id,
        ]);

        return array_slice($matches, 0, self::LIMIT);
    }
}
