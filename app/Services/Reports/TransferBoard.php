<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Transportation\TransportCrewMemberData;
use App\Data\Transportation\TransportVehicleData;
use App\Enums\Transportation\RunJobType;
use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\TransportVehicle;

/**
 * @phpstan-import-type Transfer from TransferBoardRows
 * @phpstan-import-type Crew from TransferBoardRows
 * @phpstan-import-type Vehicle from TransferBoardRows
 *
 * @phpstan-type Group array{key: string, kind: 'run'|'no_van', title: string, runId: ?int, leavesAt: ?string, endsAt: ?string, rows: list<Transfer>, vehicle: ?Vehicle, driver: ?Crew, guide: ?Crew, taken: int, seats: ?int, overSeats: bool, clashesWith: list<int>, jobClashes: list<int>}
 * @phpstan-type Job array{runId: int, time: string, jobType: string, title: string, vehicle: ?Vehicle, driver: ?Crew, guide: ?Crew, note: ?string, done: bool, clashesWith: list<int>}
 */
final class TransferBoard
{
    public function __construct(private readonly TransferBoardRows $transfers) {}

    /** @return array{groups: list<Group>, jobs: list<Job>, vehicles: list<TransportVehicleData>, crew: list<TransportCrewMemberData>, jobTypes: list<array{value: string, label: string, needsNote: bool}>, hasRoutes: bool, summary: array{guests: int, trips: int, noVan: int}} */
    public function forDate(Property $property, string $date, bool $canViewGuests, bool $canManage): array
    {
        $byRun = $unassigned = $guestCounts = [];
        foreach ($this->transfers->forDate($property, $date, $canViewGuests) as $row) {
            $guestCounts[$row['unitId']] = $row['total'];
            if ($row['runId'] !== null && ($row['vehicle'] !== null || ($row['driver']['worksFor'] ?? null) !== null)) {
                $byRun[$row['runId']][] = $row;
            } else {
                $unassigned[] = $row;
            }
        }

        $groups = [];
        $spans = [];
        uasort($byRun, static fn (array $a, array $b): int => [$a[0]['leavesAt'], $a[0]['runId']] <=> [$b[0]['leavesAt'], $b[0]['runId']]);
        foreach ($byRun as $runId => $rows) {
            $duration = $this->duration($rows);
            $group = $this->group($rows, $duration);
            $groups[] = $group;
            if ($group['vehicle'] !== null && $group['leavesAt'] !== null) {
                $start = $this->minutes($group['leavesAt']);
                $spans[$group['vehicle']['id']][] = [count($groups) - 1, $runId, $start, $start + ($duration ?? 0)];
            }
        }
        $clashes = [];
        $jobClashes = [];
        foreach ($spans as $vanSpans) {
            $count = count($vanSpans);
            foreach ($vanSpans as $position => [$index, $runId, $start, $end]) {
                for ($next = $position + 1; $next < $count; $next++) {
                    [$other, $otherRunId, $otherStart, $otherEnd] = $vanSpans[$next];
                    if ($otherStart > $end) {
                        break;
                    }
                    if ($otherStart === $start || ($otherStart < $end && $start < $otherEnd)) {
                        $clashes[$index][] = $otherRunId;
                        $clashes[$other][] = $runId;
                    }
                }
            }
        }

        $jobs = $this->jobs($property, $date);
        $vehicleIds = array_fill_keys(array_keys($spans), true);
        foreach ($jobs as $index => $job) {
            if ($job['vehicle'] === null) {
                continue;
            }
            $vehicleId = $job['vehicle']['id'];
            $vehicleIds[$vehicleId] = true;
            $minute = $this->minutes($job['time']);
            foreach ($spans[$vehicleId] ?? [] as [$groupIndex, $runId, $start, $end]) {
                if ($start > $minute) {
                    break;
                }
                if ($minute === $start || $minute < $end) {
                    $jobs[$index]['clashesWith'][] = $runId;
                    $jobClashes[$groupIndex][] = $job['runId'];
                }
            }
        }

        foreach ($groups as $index => $group) {
            $group['clashesWith'] = $clashes[$index] ?? [];
            $group['jobClashes'] = $jobClashes[$index] ?? [];
            $groups[$index] = $group;
        }
        $trips = count($groups);
        if ($unassigned !== []) {
            $groups[] = $this->group($unassigned, null, assigned: false);
        }

        return [
            'groups' => $groups,
            'jobs' => $jobs,
            'vehicles' => array_values(TransportVehicle::query()->where('property_id', $property->id)->where('mode', TransportMode::Road)
                ->where(fn ($query) => $query->where('active', true)->orWhereIntegerInRaw('id', array_keys($vehicleIds)))
                ->orderBy('name')->orderBy('id')->get()->map(TransportVehicleData::fromModel(...))->all()),
            'crew' => $canManage ? array_values(TransportCrewMember::query()->where('property_id', $property->id)->where('active', true)
                ->orderBy('name')->orderBy('id')->get()->map(TransportCrewMemberData::fromModel(...))->all()) : [],
            'jobTypes' => array_map(static fn (RunJobType $type): array => [
                'value' => $type->value, 'label' => $type->label(), 'needsNote' => $type->needsNote(),
            ], RunJobType::cases()),
            'hasRoutes' => TransportRoute::query()->where('property_id', $property->id)->where('mode', TransportMode::Road)->exists(),
            'summary' => ['guests' => array_sum($guestCounts), 'trips' => $trips, 'noVan' => count($unassigned)],
        ];
    }

    /**
     * @param  non-empty-list<Transfer>  $rows
     * @return Group
     */
    private function group(array $rows, ?int $duration, bool $assigned = true): array
    {
        $first = $rows[0];
        $taken = array_sum(array_column($rows, 'total'));
        $seats = $assigned ? $first['vehicle']['seats'] ?? null : null;
        $leaves = $assigned ? $first['leavesAt'] : null;
        $end = $leaves === null || $duration === null ? null : ($this->minutes($leaves) + $duration) % 1440;

        return [
            'key' => $assigned ? 'run:'.$first['runId'] : 'no-van',
            'kind' => $assigned ? 'run' : 'no_van',
            'title' => $assigned ? ($first['routeName'] ?? __('Transfer')) : __('No van yet'),
            'runId' => $assigned ? $first['runId'] : null,
            'leavesAt' => $leaves, 'endsAt' => $end === null ? null : sprintf('%02d:%02d', intdiv($end, 60), $end % 60),
            'rows' => $rows, 'vehicle' => $assigned ? $first['vehicle'] : null,
            'driver' => $assigned ? $first['driver'] : null, 'guide' => $assigned ? $first['guide'] : null,
            'taken' => $taken, 'seats' => $seats, 'overSeats' => $seats !== null && $taken > $seats,
            'clashesWith' => [], 'jobClashes' => [],
        ];
    }

    /** @param list<Transfer> $rows */
    private function duration(array $rows): ?int
    {
        $minutes = null;
        foreach ($rows as $row) {
            if ($row['minutes'] !== null) {
                $minutes = max($minutes ?? 0, $row['minutes']);
            }
        }

        return $minutes;
    }

    private function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    /** @return list<Job> */
    private function jobs(Property $property, string $date): array
    {
        $jobs = [];
        $runs = TransportRun::query()->where('property_id', $property->id)->where('mode', TransportMode::Road)
            ->where('kind', RunKind::Job)->where('date', $date)
            ->with([
                'vehicle' => fn ($query) => $query->where('property_id', $property->id)->where('mode', TransportMode::Road)
                    ->select('id', 'name', 'registration', 'seats'),
                'crew' => fn ($query) => $query->where('transport_crew.property_id', $property->id)
                    ->select('transport_crew.id', 'transport_crew.name', 'transport_crew.works_for'),
            ])->orderBy('leaves_at')->orderBy('id')->get();

        foreach ($runs as $run) {
            $vehicle = $run->vehicle;
            [$driver, $guide] = $this->transfers->crew($run);
            assert($run->job_type !== null && $run->leaves_at !== null);
            $jobs[] = [
                'runId' => $run->id, 'time' => substr($run->leaves_at, 0, 5), 'jobType' => $run->job_type->value,
                'title' => $run->job_type->label(), 'vehicle' => $vehicle === null ? null : [
                    'id' => $vehicle->id, 'name' => $vehicle->name, 'registration' => $vehicle->registration, 'seats' => $vehicle->seats,
                ],
                'driver' => $driver, 'guide' => $guide, 'note' => $run->note, 'done' => $run->done_at !== null, 'clashesWith' => [],
            ];
        }

        return $jobs;
    }
}
