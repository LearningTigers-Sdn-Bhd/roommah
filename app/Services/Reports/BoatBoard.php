<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRun;
use App\Services\Transportation\BoatSeats;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * One day of boat operations. A main sailing with no overrides is represented by its timetable, not a stored row.
 *
 * @phpstan-import-type Passenger from BoatBoardPassengers
 *
 * @phpstan-type Crew array{id: int, name: string, inCharge: bool}
 * @phpstan-type Job array{runId: int, time: string, jobType: string, title: string, boat: ?string, vehicleId: ?int, crew: list<Crew>, note: ?string, done: bool}
 * @phpstan-type Group array{key: string, kind: string, title: string, rows: list<Passenger>, taken: int, boarded: int, jobs?: list<Job>, direction?: string, departureId?: ?int, runId?: ?int, isMain?: bool, isExtra?: bool, leavesAt?: string, arrivesAt?: ?string, pickupPoint?: ?string, timeChanged?: bool, seats?: ?int, boat?: ?string, vehicleId?: ?int, crew?: list<Crew>, cancelled?: bool, note?: ?string}
 */
final class BoatBoard
{
    public function __construct(private readonly BoatBoardPassengers $passengers, private readonly BoatSeats $seats) {}

    /**
     * @param  Builder<TransportDeparture>  $departures
     * @param  list<TransportDirection>  $directions
     * @return Collection<int, TransportDeparture>
     */
    private function timetable(Builder $departures, array $directions, \Closure $boatRoute, \Closure $boatVehicle): Collection
    {
        return (clone $departures)->whereIn('direction', $directions)->with([
            'route' => $boatRoute, 'route.defaultVehicle' => $boatVehicle, 'defaultVehicle' => $boatVehicle, 'crew',
        ])->get()->keyBy('id');
    }

    /**
     * The request accepts both, in, out and other as board tabs.
     *
     * @param  non-empty-list<int>|null  $rowKeys
     * @return array{groups: list<Group>, hasDepartures: bool}
     */
    public function forDate(Property $property, string $date, string $tab, bool $canViewGuests, bool $manifest = false, ?array $rowKeys = null): array
    {
        $directions = match ($tab) {
            'in' => [TransportDirection::In],
            'out' => [TransportDirection::Out],
            default => TransportDirection::cases(),
        };
        $othersTab = $tab === 'other';
        $showOthers = $tab === 'both' || $othersTab;
        $boatRoute = fn ($query) => $query->where('property_id', $property->id)->where('mode', TransportMode::Boat);
        $boatVehicle = fn ($query) => $query->where('property_id', $property->id)->where('mode', TransportMode::Boat);
        $departures = TransportDeparture::query()->where('property_id', $property->id)->whereHas('route', $boatRoute);
        $timetable = $othersTab ? new Collection : $this->timetable($departures, $directions, $boatRoute, $boatVehicle);
        $hasDepartures = ! $manifest && ($timetable->isNotEmpty() || ($tab !== 'both' && $departures->exists()));

        $runs = $othersTab && $rowKeys !== null ? [] : TransportRun::query()
            ->where('property_id', $property->id)->where('mode', TransportMode::Boat)->where('date', $date)
            ->where(function (Builder $query) use ($tab, $othersTab, $timetable, $directions, $rowKeys): void {
                if ($othersTab) {
                    $query->where('kind', RunKind::Job);

                    return;
                }

                $query->whereIntegerInRaw('transport_departure_id', $timetable->modelKeys())
                    ->orWhere(fn (Builder $extra) => $extra->whereNull('transport_departure_id')->where('kind', RunKind::Guests)->whereIn('direction', $directions));

                if ($tab === 'both' && $rowKeys === null) {
                    $query->orWhere('kind', RunKind::Job);
                }
            })
            ->with(['vehicle' => $boatVehicle, 'crew'])->orderBy('id')->get();

        $byDeparture = [];
        $mains = [];
        $jobs = [];
        $sailings = [];

        foreach ($runs as $run) {
            if ($run->kind === RunKind::Job) {
                $jobs[] = $this->job($run);
            } elseif ($run->transport_departure_id !== null) {
                $byDeparture[$run->transport_departure_id][] = $run;
            } else {
                $sailings[] = $this->sailing(null, $run);
            }
        }

        foreach ($timetable as $departure) {
            $stored = $byDeparture[$departure->id] ?? [];
            $mains[$departure->id] = $stored[0]->id ?? null;
            foreach ($stored === [] ? [null] : $stored as $run) {
                $sailings[] = $this->sailing($departure, $run, $run?->id === $mains[$departure->id]);
            }
        }

        $byGroup = [];
        foreach ($directions as $direction) {
            foreach ($this->passengers->rows($property, $date, $direction, $tab, $canViewGuests, $mains, $rowKeys) as [$key, $passenger]) {
                $byGroup[$key][] = $passenger;
            }
        }

        usort($sailings, static fn (array $a, array $b): int => [$a['leavesAt'], $a['runId'] ?? $a['departureId'], $a['runId'] !== null]
            <=> [$b['leavesAt'], $b['runId'] ?? $b['departureId'], $b['runId'] !== null]);
        $groups = [];

        foreach ($sailings as $sailing) {
            $rows = $byGroup[$sailing['key']] ?? [];
            $departure = $sailing['departureId'] === null ? null : $timetable->get($sailing['departureId']);
            if ($manifest && $sailing['cancelled']) {
                continue;
            }

            if ($rows === [] && ($rowKeys !== null || ($departure !== null && ! $departure->active && ! $sailing['cancelled']))) {
                continue;
            }

            $groups[] = $sailing + $this->group($sailing['key'], $sailing['title'], $rows);
        }

        $hasOperations = $othersTab || $groups !== [] || $byGroup !== [] || $jobs !== [];
        if ($showOthers) {
            usort($jobs, static fn (array $a, array $b): int => [$a['time'], $a['runId']] <=> [$b['time'], $b['runId']]);

            foreach (['charter' => __('Charter'), 'own' => __('Own boat')] as $key => $title) {
                if (isset($byGroup[$key]) || ($rowKeys === null && $hasOperations)) {
                    $rows = $byGroup[$key] ?? [];
                    usort($rows, static fn (array $a, array $b): int => [$a['time'], $a['legId']] <=> [$b['time'], $b['legId']]);
                    $groups[] = $this->group($key, $title, $rows);
                }
            }

            if ($hasOperations && $rowKeys === null) {
                $groups[] = $this->group('jobs', __('Boat jobs'), []) + ['jobs' => $jobs];
            }
        }

        if (isset($byGroup['not-set'])) {
            $groups[] = $this->group('not-set', __('Boat not set: follow up'), $byGroup['not-set']);
        }

        return ['groups' => $groups, 'hasDepartures' => $hasDepartures];
    }

    /** @return array{key: string, kind: 'sailing', title: string, direction: string, departureId: ?int, runId: ?int, isMain: bool, isExtra: bool, leavesAt: string, arrivesAt: ?string, pickupPoint: ?string, timeChanged: bool, seats: ?int, boat: ?string, vehicleId: ?int, crew: list<Crew>, cancelled: bool} */
    private function sailing(?TransportDeparture $departure, ?TransportRun $run, bool $isMain = false): array
    {
        $direction = $departure->direction ?? $run?->direction;
        assert($direction !== null);
        $leavesAt = $this->time($run->leaves_at ?? $departure?->leaves_at);
        assert($leavesAt !== null);
        $arrivesAt = $this->time($run->arrives_at ?? $departure?->arrives_at);
        $boat = $run === null ? ($departure->defaultVehicle ?? $departure?->route->defaultVehicle) : $run->vehicle;

        return [
            'key' => $run === null ? 'departure:'.$departure?->id : 'run:'.$run->id,
            'kind' => 'sailing',
            'title' => $direction->label(TransportMode::Boat),
            'direction' => $direction->value,
            'departureId' => $departure?->id,
            'runId' => $run?->id,
            'isMain' => $isMain,
            'isExtra' => $departure === null,
            'leavesAt' => $leavesAt,
            'arrivesAt' => $arrivesAt,
            'pickupPoint' => $run->pickup_point ?? $departure?->pickup_point,
            'timeChanged' => $departure !== null && ($leavesAt !== $this->time($departure->leaves_at) || $arrivesAt !== $this->time($departure->arrives_at)),
            'seats' => $this->seats->limit($departure, $run),
            'boat' => $boat?->name,
            'vehicleId' => $boat?->id,
            'crew' => $this->crew($run->crew ?? $departure?->crew),
            'note' => $run?->note,
            'cancelled' => $run?->cancelled_at !== null,
        ];
    }

    /** @return Job */
    private function job(TransportRun $run): array
    {
        assert($run->job_type !== null && $run->leaves_at !== null);

        return [
            'runId' => $run->id,
            'time' => substr($run->leaves_at, 0, 5),
            'jobType' => $run->job_type->value,
            'title' => $run->job_type->label(),
            'boat' => $run->vehicle?->name,
            'vehicleId' => $run->vehicle?->id,
            'crew' => $this->crew($run->crew),
            'note' => $run->note,
            'done' => $run->done_at !== null,
        ];
    }

    /**
     * @param  Collection<int, TransportCrewMember>|null  $members
     * @return list<Crew>
     */
    private function crew(?Collection $members): array
    {
        $crew = [];
        foreach ($members ?? [] as $member) {
            /** @var Pivot $pivot */
            $pivot = $member->getRelation('pivot');
            $crew[] = ['id' => $member->id, 'name' => $member->name, 'inCharge' => (bool) $pivot->getAttribute('in_charge')];
        }

        return $crew;
    }

    private function time(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }

    /**
     * @param  list<Passenger>  $rows
     * @return Group
     */
    private function group(string $key, string $title, array $rows): array
    {
        $taken = $boarded = 0;
        foreach ($rows as $row) {
            $taken += $row['total'];
            $boarded += $row['boarded'] ? $row['total'] : 0;
        }

        return [
            'key' => $key, 'kind' => $key === 'not-set' ? 'not_set' : $key,
            'title' => $title, 'rows' => $rows, 'taken' => $taken, 'boarded' => $boarded,
        ];
    }
}
