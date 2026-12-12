<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Data\Reservations\ArrivalImportResultData;
use App\Data\Reservations\ArrivalImportRowData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Data\Reservations\UnitPickData;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Reservations\ArrivalImportPlanner;
use App\Services\Reservations\ArrivalImportReader;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Confirms an arrival CSV import atomically through CreateBooking, serializing concurrent retries
 * per property and revalidating live availability and deferred dependencies under lock.
 */
final class ImportArrivals
{
    public function __construct(
        private ArrivalImportReader $reader,
        private ArrivalImportPlanner $planner,
        private CreateBooking $createBooking,
    ) {}

    public function __invoke(
        ?User $actor,
        Property $property,
        UploadedFile|string $file,
        ?string $restrictionOverrideReason = null,
    ): ArrivalImportResultData {
        $read = $this->reader->read($file);

        return DB::transaction(function () use ($actor, $property, $read, $restrictionOverrideReason): ArrivalImportResultData {
            // Serialize retries without blocking property foreign keys taken by ordinary bookings.
            DB::selectOne('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['arrival-import:'.$property->id]);

            $preview = $this->planner->plan($property, $read['rows'], $read['format']);

            if ($preview->blockedDependencyCount > 0) {
                throw ActionRefused::because(
                    'One or more rows depend on features not yet available ('.implode(', ', $preview->dependencies).'). Remove those rows before importing.',
                    'blocked_dependency',
                );
            }

            if ($preview->problemCount > 0) {
                throw ActionRefused::because(
                    'One or more rows have validation or availability problems. Fix the file and preview again.',
                    'import_has_problems',
                );
            }

            if ($preview->importableCount === 0) {
                if ($preview->alreadyImportedCount > 0 || $preview->skippedCount > 0) {
                    return new ArrivalImportResultData(
                        createdCount: 0,
                        skippedCount: $preview->skippedCount,
                        alreadyImportedCount: $preview->alreadyImportedCount,
                        reservationIds: [],
                        references: [],
                    );
                }

                throw ActionRefused::because('There are no importable rows in this file.', 'nothing_to_import');
            }

            $grouped = $this->groupImportableRows($preview->rows);
            $roomTypeIds = array_unique(array_column(array_merge(...array_values($grouped)), 'roomTypeId'));
            RoomType::query()->where('property_id', $property->id)->whereIn('id', $roomTypeIds)
                ->orderBy('id')->lockForUpdate()->get(['id']);
            $sourceIds = array_values(array_unique(array_filter(array_map(
                static fn (ArrivalImportRowData $row): ?int => $row->bookingSourceId,
                $preview->rows,
            ))));
            $sources = BookingSource::query()
                ->where('property_id', $property->id)
                ->whereIn('id', $sourceIds)
                ->get()
                ->keyBy('id');

            $reservationIds = [];
            $references = [];

            foreach ($grouped as $groupNo => $rows) {
                $first = $rows[0];
                $source = $first->bookingSourceId === null ? null : $sources->get($first->bookingSourceId);

                if ($source === null) {
                    throw ActionRefused::because(sprintf('Booking source missing for group %s.', $groupNo), 'booking_source_not_available');
                }

                $bookingData = $this->buildBookingData((string) $groupNo, $rows, $source, $restrictionOverrideReason);
                $result = ($this->createBooking)($actor, $property, $bookingData);

                if ($result->isRefused() || $result->reservation === null) {
                    throw ActionRefused::because(
                        sprintf('Import refused for %s (%s). No bookings were created.', $groupNo, (string) $result->refusal),
                        (string) ($result->refusal ?? 'booking_refused'),
                    );
                }

                $reservationIds[] = $result->reservation->id;
                $references[] = $result->reservation->reference;
            }

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('reservation.arrivals_imported')
                ->withProperties([
                    'property_id' => $property->id,
                    'format' => $read['format'],
                    'created_count' => count($reservationIds),
                    'skipped_count' => $preview->skippedCount,
                    'already_imported_count' => $preview->alreadyImportedCount,
                    'references' => $references,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Arrival list imported');

            return new ArrivalImportResultData(
                createdCount: count($reservationIds),
                skippedCount: $preview->skippedCount,
                alreadyImportedCount: $preview->alreadyImportedCount,
                reservationIds: $reservationIds,
                references: $references,
            );
        });
    }

    /**
     * @param  list<ArrivalImportRowData>  $rows
     * @return array<string, list<ArrivalImportRowData>>
     */
    private function groupImportableRows(array $rows): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            if (! $row->outcome->imports()) {
                continue;
            }

            $grouped[$row->groupNo][] = $row;
        }

        return $grouped;
    }

    /**
     * @param  list<ArrivalImportRowData>  $rows
     */
    private function buildBookingData(
        string $groupNo,
        array $rows,
        BookingSource $source,
        ?string $restrictionOverrideReason,
    ): NewBookingData {
        $first = $rows[0];
        $units = [];
        $guests = [];
        $picks = [];

        foreach ($rows as $index => $row) {
            $units[] = new NewUnitData(
                roomTypeId: (int) $row->roomTypeId,
                ratePlanId: (int) $row->ratePlanId,
                arrivalDate: CarbonImmutable::parse((string) $row->arrival)->startOfDay(),
                departureDate: CarbonImmutable::parse((string) $row->departure)->startOfDay(),
                arrivalTime: $row->arrivalTime,
                departureTime: $row->departureTime,
                adults: $row->adults,
                childAges: $row->children > 0 ? array_fill(0, $row->children, 5) : [],
                overrideTotal: $row->total,
                overrideReason: sprintf('Imported from arrival list (%s)', $row->resNo),
                restrictionOverrideReason: $restrictionOverrideReason,
            );

            $guests[] = new NewBookingGuestData(
                profile: ['full_name' => $row->guest],
                unitIndex: $index,
            );

            if ($row->roomId !== null) {
                $picks[] = new UnitPickData(unitIndex: $index, roomId: $row->roomId);
            }
        }

        $notes = implode("\n", array_values(array_filter(array_map(
            static fn (ArrivalImportRowData $row): ?string => $row->notes,
            $rows,
        ))));

        return new NewBookingData(
            bookingSource: $source,
            units: $units,
            guests: $guests,
            picks: $picks,
            externalReference: $groupNo,
            groupName: count($rows) > 1 ? mb_substr(sprintf('%s (%s)', $first->guest, $groupNo), 0, 150) : null,
            companyId: $first->companyId,
            notes: $notes !== '' ? $notes : null,
        );
    }
}
