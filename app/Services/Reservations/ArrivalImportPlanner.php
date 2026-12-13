<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ArrivalImportPreviewData;
use App\Data\Reservations\ArrivalImportRowData;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\ArrivalImportOutcome;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Rooms\SellUnit;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Matches raw arrival rows to property records, groups related references, flags deferred dependencies,
 * and validates live Roommah availability. Read-only.
 */
final class ArrivalImportPlanner
{
    public function __construct(
        private FirstBusinessDate $firstBusinessDate,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private ArrivalImportRowParser $parser,
        private ArrivalImportAvailabilityChecker $availabilityChecker,
    ) {}

    /**
     * @param  list<array<string, string|int>>  $rawRows
     */
    public function plan(Property $property, array $rawRows, string $format = 'roommah_csv'): ArrivalImportPreviewData
    {
        $businessDate = $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);

        $roomTypes = RoomType::query()
            ->where('property_id', $property->id)
            ->active()
            ->where('sell_unit', SellUnit::Room)
            ->get()
            ->keyBy('id');

        $rooms = Room::query()
            ->where('property_id', $property->id)
            ->active()
            ->get()
            ->keyBy(static fn (Room $room): string => Str::lower($room->number));

        $planIds = $this->enterPricePlanIds($property);

        $companies = Company::query()
            ->where('property_id', $property->id)
            ->where('status', CompanyStatus::Active)
            ->get()
            ->keyBy(static fn (Company $company): string => Str::lower(Str::squish($company->name)));

        $sources = BookingSource::query()
            ->where('property_id', $property->id)
            ->active()
            ->where('type', '!=', BookingSourceType::BookingEngine)
            ->get();

        $resNos = array_map(static fn (array $row): string => Str::upper(trim((string) ($row['res_no'] ?? ''))), $rawRows);
        $counts = array_count_values(array_filter($resNos));
        $groupNos = array_values(array_unique(array_filter(array_map($this->parser->groupNo(...), $resNos))));

        $imported = $groupNos === []
            ? []
            : Reservation::query()
                ->where('property_id', $property->id)
                ->whereIn(DB::raw('upper(external_reference)'), $groupNos)
                ->pluck('external_reference')
                ->map(static fn (string $ref): string => Str::upper($ref))
                ->all();

        $goLive = $this->firstBusinessDate->date($property);
        $context = compact('goLive', 'businessDate', 'roomTypes', 'rooms', 'planIds', 'companies', 'sources', 'counts', 'imported');
        $planned = array_map(fn (array $raw): ArrivalImportRowData => $this->planRow($raw, $context), $rawRows);
        $checked = $this->availabilityChecker->check($planned, $roomTypes);

        return $this->summarize($format, $checked);
    }

    /**
     * @param  array<string, string|int>  $raw
     * @param  array<string, mixed>  $context
     */
    private function planRow(array $raw, array $context): ArrivalImportRowData
    {
        $problems = [];
        $dependencies = [];
        $value = static fn (string $key): string => trim((string) ($raw[$key] ?? ''));

        $resNo = Str::upper($value('res_no'));
        $groupNo = $this->parser->groupNo($resNo);
        $guest = $this->parser->cleanGuestName($value('guest'));
        $status = Str::lower(Str::squish($value('status')));

        if ($groupNo === '' || Str::length($resNo) > 100) {
            $problems[] = 'Enter a reservation reference with at most 100 characters.';
        } elseif (($context['counts'][$resNo] ?? 0) > 1) {
            $problems[] = sprintf('Duplicate res_no %s in file.', $resNo);
        }

        if ($guest === '' || Str::length($guest) > 150) {
            $problems[] = 'Enter a guest name with at most 150 characters.';
        }

        [$arrival, $arrivalTime] = $this->parser->parseDateTime($value('arrival'));
        [$departure, $departureTime] = $this->parser->parseDateTime($value('departure'));

        if ($arrival === null) {
            $problems[] = 'Missing or unreadable arrival date.';
        }

        if ($departure === null || ($arrival !== null && ($departure->lte($arrival) || $arrival->diffInDays($departure) > 365))) {
            $problems[] = 'Enter a valid departure within 365 nights after arrival.';
        }

        $adults = (int) $value('adults');
        $children = (int) $value('children');
        if (preg_match('/\A[1-9]\d?\z/', $value('adults')) !== 1 || preg_match('/\A\d{0,2}\z/', $value('children')) !== 1) {
            $problems[] = 'Enter whole-number guest counts with at least one adult.';
        }

        $total = $this->parser->parseMoney($value('total'));
        $deposit = $this->parser->parseMoney($value('deposit'));

        if ($total === null) {
            $problems[] = 'Missing or unreadable total.';
        }

        if ($value('deposit') !== '' && $deposit === null) {
            $problems[] = 'Unreadable deposit.';
        }

        $outcome = $this->parser->classifyOutcome($status, $arrival, $context['businessDate'], $departure, $context['goLive'], $groupNo, $context['imported'], $dependencies, $problems);
        $outcome = $this->parser->checkRowDependencies($outcome, $deposit, $value('boat_in'), $value('boat_out'), $value('source'), $value('notes'), $dependencies, $problems);
        $isActive = ! in_array($outcome, [ArrivalImportOutcome::Skipped, ArrivalImportOutcome::AlreadyImported], true);

        /** @var Room|null $room */
        $room = $value('room') !== '' ? $context['rooms']->get(Str::lower($value('room'))) : null;

        if ($outcome->isPastStay() && $room === null) {
            $problems[] = 'Specify the occupied room for a past stay.';
        } elseif ($value('room') !== '' && $room === null) {
            $problems[] = sprintf('Unknown room %s.', $value('room'));
        }

        /** @var RoomType|null $roomType */
        $roomType = $value('room_type') !== '' ? $this->parser->matchRoomType($context['roomTypes'], $value('room_type')) : null;

        if ($value('room_type') !== '' && $roomType === null && $room === null) {
            $problems[] = sprintf('Unknown room type %s.', $value('room_type'));
        }

        if ($room !== null) {
            if ($roomType !== null && $roomType->id !== $room->room_type_id) {
                $problems[] = sprintf('Room %s is not a %s.', $room->number, $roomType->name);
            }

            $roomType = $context['roomTypes']->get($room->room_type_id);
        }

        if ($room === null && $roomType === null && $value('room') === '' && $value('room_type') === '') {
            $problems[] = 'Provide a room or room_type.';
        }

        if ($roomType !== null && ($adults > $roomType->max_adults || $children > $roomType->max_children)) {
            $problems[] = sprintf('%s allows at most %d adults and %d children.', $roomType->name, $roomType->max_adults, $roomType->max_children);
        }

        $planId = $roomType === null ? null : ($context['planIds'][$roomType->id] ?? null);

        if ($roomType !== null && $planId === null) {
            $problems[] = sprintf('%s has no active Per room or Per guest rate plan for imported totals.', $roomType->name);
        }

        /** @var Company|null $company */
        $company = $value('company') !== '' ? $context['companies']->get(Str::lower(Str::squish($value('company')))) : null;

        if ($value('company') !== '' && $company === null) {
            $problems[] = sprintf('Unknown company %s.', $value('company'));
        }

        $source = $this->parser->matchSource($context['sources'], $value('source'), $company !== null);

        if ($source === null) {
            $problems[] = $value('source') === '' ? 'No default booking source available; specify source.' : sprintf('Unknown booking source %s.', $value('source'));
        } elseif ($source->type === BookingSourceType::Company && $company === null) {
            $problems[] = sprintf('Booking source %s requires a company.', $source->name);
        }

        return new ArrivalImportRowData(
            line: (int) ($raw['line'] ?? 0),
            resNo: $resNo,
            groupNo: $groupNo,
            guest: $guest,
            room: $room->number ?? ($value('room') !== '' ? $value('room') : null),
            roomType: $roomType->name ?? ($value('room_type') !== '' ? $value('room_type') : null),
            arrival: $arrival?->toDateString(),
            arrivalTime: $arrivalTime,
            departure: $departure?->toDateString(),
            departureTime: $departureTime,
            adults: $adults,
            children: $children,
            total: $total,
            deposit: $deposit === '0.00' ? null : $deposit,
            company: $company->name ?? ($value('company') !== '' ? $value('company') : null),
            source: $source->name ?? ($value('source') !== '' ? $value('source') : null),
            boatIn: $value('boat_in') !== '' ? $value('boat_in') : null,
            boatOut: $value('boat_out') !== '' ? $value('boat_out') : null,
            notes: $value('notes') !== '' ? $value('notes') : null,
            status: $status !== '' ? $status : null,
            outcome: $outcome,
            problems: $isActive ? $problems : [],
            dependencies: array_values(array_unique($dependencies)),
            roomTypeId: $roomType?->id,
            roomId: $room?->id,
            ratePlanId: $planId,
            companyId: $company?->id,
            bookingSourceId: $source?->id,
        );
    }

    /**
     * @return array<int, int>
     */
    private function enterPricePlanIds(Property $property): array
    {
        $plans = RatePlan::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereIn('pricing_basis', [PricingBasis::PerRoom, PricingBasis::PerGuest])
            ->ordered()
            ->with('roomTypes:id')
            ->get(['id']);

        $byRoomType = [];

        foreach ($plans as $plan) {
            foreach ($plan->roomTypes as $roomType) {
                $byRoomType[$roomType->id] ??= $plan->id;
            }
        }

        return $byRoomType;
    }

    /**
     * @param  list<ArrivalImportRowData>  $rows
     */
    private function summarize(string $format, array $rows): ArrivalImportPreviewData
    {
        $groups = [];
        $dependencies = [];
        $counts = array_fill_keys(array_column(ArrivalImportOutcome::cases(), 'value'), 0);
        $problems = 0;

        foreach ($rows as $row) {
            $counts[$row->outcome->value]++;
            $problems += $row->problems !== [] ? 1 : 0;
            array_push($dependencies, ...$row->dependencies);

            $key = $row->groupNo !== '' ? $row->groupNo : 'LINE-'.$row->line;
            $groups[$key] ??= ['group_no' => $key, 'row_count' => 0, 'guest' => $row->guest, 'imports' => false];
            $groups[$key]['row_count']++;
            $groups[$key]['imports'] = $groups[$key]['imports'] || $row->outcome->imports();
        }

        return new ArrivalImportPreviewData(
            format: $format,
            rows: $rows,
            groups: array_values($groups),
            importableCount: count(array_filter($rows, static fn (ArrivalImportRowData $row): bool => $row->outcome->imports())),
            skippedCount: $counts[ArrivalImportOutcome::Skipped->value],
            alreadyImportedCount: $counts[ArrivalImportOutcome::AlreadyImported->value],
            problemCount: $problems,
            blockedDependencyCount: $counts[ArrivalImportOutcome::BlockedDependency->value],
            dependencies: array_values(array_unique($dependencies)),
        );
    }
}
