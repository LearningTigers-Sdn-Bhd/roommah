<?php

declare(strict_types=1);

namespace App\Data\Transportation;

use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Transportation\UnitTransportLeg;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of a reservation's Transport tab. A leg that is not set has no `legId`.
 */
#[TypeScript]
final class TransportLegRowData extends Data
{
    public function __construct(
        public int $unitId,
        public TransportMode $mode,
        public TransportDirection $direction,
        public int $part,
        public ?int $legId,
        public ?TransportChargeType $chargeType,
        public ?int $routeId,
        public ?string $routeName,
        public ?string $time,
        public ?string $flightNumber,
        public ?int $bags,
        public ?string $note,
        public ?string $handoverNote,
        public bool $canChange,
        public ?int $departureId = null,
        public ?int $runId = null,
    ) {}

    public static function fromLeg(UnitTransportLeg $leg, ?string $unitTime, bool $canChange): self
    {
        return new self(
            $leg->reservation_unit_id, $leg->mode, $leg->direction, $leg->part, $leg->id, $leg->charge_type,
            $leg->transport_route_id ?? $leg->departure?->transport_route_id, $leg->route->name ?? $leg->departure?->route->name,
            $leg->mode === TransportMode::Road ? self::hhmm($leg->pickup_time) : self::hhmm($unitTime),
            $leg->flight_number, $leg->bags, $leg->note, $leg->handover_note, $canChange,
            $leg->transport_departure_id, $leg->transport_run_id,
        );
    }

    public static function notSet(int $unitId, TransportMode $mode, TransportDirection $direction, bool $canChange): self
    {
        return new self($unitId, $mode, $direction, 1, null, null, null, null, null, null, null, null, null, $canChange);
    }

    private static function hhmm(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }
}
