<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\ArrivalImportOutcome;
use App\Enums\Reservations\BookingSourceType;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\RoomType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Parses and matches individual arrival-import row values and classifies deferred/out-of-scope dependencies.
 */
final class ArrivalImportRowParser
{
    /** @var list<string> */
    private const array TITLES = ['mr', 'mrs', 'ms', 'mdm', 'miss', 'dr', 'madam', 'mister'];

    /** @var list<string> */
    private const array CUT_LIST_TOKENS = ['bukku', 'loyverse', 'wastays', 'qne', 'pos'];

    public function groupNo(string $resNo): string
    {
        return Str::upper((string) preg_replace('/-\d+$/', '', trim($resNo)));
    }

    public function cleanGuestName(string $name): string
    {
        $clean = Str::squish($name);

        foreach (self::TITLES as $title) {
            $clean = (string) preg_replace('/^'.preg_quote($title, '/').'\.?\s+/i', '', $clean);
        }

        return trim($clean);
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: string|null}
     */
    public function parseDateTime(string $raw): array
    {
        if ($raw === '') {
            return [null, null];
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y h:i:s A', 'd/m/Y H:i:s', 'd/m/Y H:i', 'Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!'.$format, $raw);

                if ($parsed !== null && $parsed->format($format) === $raw) {
                    $hasTime = str_contains($format, ':i');

                    return [$parsed->startOfDay(), $hasTime ? $parsed->format('H:i') : null];
                }
            } catch (Throwable) {
            }
        }

        return [null, null];
    }

    public function parseMoney(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        $clean = str_replace([',', ' '], '', $raw);

        if (preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $clean) !== 1) {
            return null;
        }

        return (string) BigDecimal::of($clean)->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * @param  Collection<int, RoomType>  $roomTypes
     */
    public function matchRoomType(Collection $roomTypes, string $given): ?RoomType
    {
        $normalize = static fn (string $name): string => Str::squish((string) preg_replace('/[()]|\broom\b/i', ' ', Str::lower($name)));
        $needle = $normalize($given);
        $matches = $roomTypes->filter(static fn (RoomType $type): bool => $normalize($type->name) === $needle);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * @param  Collection<int, BookingSource>  $sources
     */
    public function matchSource(Collection $sources, string $given, bool $hasCompany): ?BookingSource
    {
        if ($given !== '') {
            $needle = Str::lower(Str::squish($given));

            return $sources->first(static fn (BookingSource $source): bool => Str::lower(Str::squish($source->name)) === $needle);
        }

        if ($hasCompany) {
            return $sources->first(static fn (BookingSource $source): bool => $source->type === BookingSourceType::Company);
        }

        return $sources->first(static fn (BookingSource $source): bool => Str::lower($source->name) === 'phone')
            ?? $sources->first(static fn (BookingSource $source): bool => $source->type === BookingSourceType::Direct);
    }

    public function mentionsCutListIntegration(string $source, string $notes): bool
    {
        $haystack = Str::lower($source.' '.$notes);

        foreach (self::CUT_LIST_TOKENS as $token) {
            if (preg_match('/\b'.preg_quote($token, '/').'\b/', $haystack) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $imported
     * @param  list<string>  $dependencies
     * @param  list<string>  $problems
     */
    public function classifyOutcome(
        string $status,
        ?CarbonImmutable $arrival,
        CarbonImmutable $businessDate,
        ?CarbonImmutable $departure,
        ?CarbonImmutable $goLive,
        string $groupNo,
        array $imported,
        array &$dependencies,
        array &$problems,
    ): ArrivalImportOutcome {
        if (in_array($status, ['cancelled', 'canceled', 'no_show', 'no-show', 'no show', 'void', 'released'], true)) {
            return ArrivalImportOutcome::Skipped;
        }

        if ($groupNo !== '' && in_array($groupNo, $imported, true)) {
            return ArrivalImportOutcome::AlreadyImported;
        }

        if ($arrival !== null && $arrival->lt($businessDate) && ($goLive === null || $arrival->lt($goLive))) {
            $dependencies[] = 'legacy_stay_ingestion';
            $problems[] = 'Arrival predates the first business date. Use the legacy migration workflow when available.';

            return ArrivalImportOutcome::BlockedDependency;
        }

        if (in_array($status, ['hold', 'hold confirm booking', 'tentative', 'unconfirmed'], true)) {
            $dependencies[] = 'hold_creation';
            $problems[] = 'Tentative/hold bookings require the holds workflow (Phase 16) and cannot be imported yet.';

            return ArrivalImportOutcome::BlockedDependency;
        }

        if (! in_array($status, ['', 'confirmed', 'confirm booking', 'in_house', 'in-house', 'in house', 'checked_in', 'checked-in', 'checked in', 'checked_out', 'checked-out', 'checked out', 'departed', 'completed'], true)) {
            $problems[] = 'Unrecognized reservation status.';
        }

        if ($arrival !== null && $arrival->lt($businessDate) && $departure !== null) {
            return $departure->gt($businessDate) ? ArrivalImportOutcome::PastInHouse : ArrivalImportOutcome::PastCheckedOut;
        }

        return ArrivalImportOutcome::Booking;
    }

    /**
     * @param  list<string>  $dependencies
     * @param  list<string>  $problems
     */
    public function checkRowDependencies(
        ArrivalImportOutcome $outcome,
        ?string $deposit,
        string $boatIn,
        string $boatOut,
        string $source,
        string $notes,
        array &$dependencies,
        array &$problems,
    ): ArrivalImportOutcome {
        if (in_array($outcome, [ArrivalImportOutcome::Skipped, ArrivalImportOutcome::AlreadyImported], true)) {
            return $outcome;
        }

        if ($deposit !== null && $deposit !== '0.00') {
            $dependencies[] = 'deposit_posting';
            $problems[] = 'Old-system deposits cannot be posted through arrival import. Reconcile the deposit before importing.';
            $outcome = ArrivalImportOutcome::BlockedDependency;
        }

        if ($boatIn !== '' || $boatOut !== '') {
            $dependencies[] = 'transportation_boats';
            $problems[] = 'Row includes boat transport times, which requires the transportation module (Phase 23) and cannot be silently dropped.';
            $outcome = ArrivalImportOutcome::BlockedDependency;
        }

        if ($this->mentionsCutListIntegration($source, $notes)) {
            $dependencies[] = 'out_of_scope_integration';
            $problems[] = 'Row references an out-of-scope integration and cannot be imported.';
            $outcome = ArrivalImportOutcome::BlockedDependency;
        }

        return $outcome;
    }
}
