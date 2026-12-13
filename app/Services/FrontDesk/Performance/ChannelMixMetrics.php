<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\UnitNight;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Computes room-night channel mix by booking source, by source type, and by company in fixed grouped queries.
 * Shares always sum to 100% when nights > 0 via ShareRounder.
 */
final class ChannelMixMetrics
{
    public function __construct(private ShareRounder $rounder) {}

    /**
     * @return array{
     *     total_nights: int,
     *     by_source: list<array{source_id: int|null, name: string, type: string|null, nights: int, share: int, room_total: string}>,
     *     by_type: list<array{type: string, nights: int, share: int, room_total: string}>,
     *     by_company: list<array{company_id: int, name: string, nights: int, share: int, room_total: string}>,
     * }
     */
    public function forRange(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $live = [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value];

        $sourceRows = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->join('reservations', 'reservations.id', '=', 'reservation_units.reservation_id')
            ->leftJoin('booking_sources', 'booking_sources.id', '=', 'reservations.booking_source_id')
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', $live)
            ->whereBetween('unit_nights.date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('reservations.booking_source_id', 'booking_sources.name', 'booking_sources.type')
            ->selectRaw('reservations.booking_source_id as source_id, COALESCE(booking_sources.name, ?) as name, booking_sources.type as type, COUNT(*) as nights, COALESCE(SUM(unit_nights.amount), 0) as room_total', [(string) __('Unspecified')])
            ->orderByDesc('nights')
            ->orderBy('name')
            ->get();

        $totalNights = (int) $sourceRows->sum(static fn ($r): int => (int) $r->getAttribute('nights'));
        $sourceCounts = array_values($sourceRows->map(static fn ($r): int => (int) $r->getAttribute('nights'))->all());
        $sourceShares = $this->rounder->percentages($sourceCounts);

        $bySource = [];
        foreach ($sourceRows->values() as $idx => $row) {
            $bySource[] = [
                'source_id' => $row->getAttribute('source_id') !== null ? (int) $row->getAttribute('source_id') : null,
                'name' => (string) $row->getAttribute('name'),
                'type' => $row->getAttribute('type') !== null ? (string) $row->getAttribute('type') : null,
                'nights' => (int) $row->getAttribute('nights'),
                'share' => $sourceShares[$idx] ?? 0,
                'room_total' => (string) BigDecimal::of((string) $row->getAttribute('room_total'))->toScale(2),
            ];
        }

        // Group by type in memory from the already-aggregated source rows (zero extra DB query).
        $typeBuckets = [];
        foreach ($bySource as $item) {
            $type = $item['type'] ?? 'unspecified';
            if (! isset($typeBuckets[$type])) {
                $typeBuckets[$type] = ['nights' => 0, 'room_total' => BigDecimal::zero()];
            }
            $typeBuckets[$type]['nights'] += $item['nights'];
            $typeBuckets[$type]['room_total'] = $typeBuckets[$type]['room_total']->plus($item['room_total']);
        }
        uasort($typeBuckets, static fn (array $a, array $b): int => $b['nights'] <=> $a['nights']);
        $typeShares = $this->rounder->percentages(array_values(array_map(static fn (array $b): int => $b['nights'], $typeBuckets)));

        $byType = [];
        $idx = 0;
        foreach ($typeBuckets as $type => $bucket) {
            $byType[] = [
                'type' => $type,
                'nights' => $bucket['nights'],
                'share' => $typeShares[$idx++] ?? 0,
                'room_total' => (string) $bucket['room_total']->toScale(2),
            ];
        }

        // Company breakdown for reservations linked to a company.
        $companyRows = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->join('reservations', 'reservations.id', '=', 'reservation_units.reservation_id')
            ->join('companies', 'companies.id', '=', 'reservations.company_id')
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', $live)
            ->whereBetween('unit_nights.date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('companies.id', 'companies.name')
            ->selectRaw('companies.id as company_id, companies.name as name, COUNT(*) as nights, COALESCE(SUM(unit_nights.amount), 0) as room_total')
            ->orderByDesc('nights')
            ->orderBy('companies.name')
            ->get();

        $companyShares = $this->rounder->percentages(array_values($companyRows->map(static fn ($r): int => (int) $r->getAttribute('nights'))->all()));
        $byCompany = [];
        foreach ($companyRows->values() as $cIdx => $row) {
            $byCompany[] = [
                'company_id' => (int) $row->getAttribute('company_id'),
                'name' => (string) $row->getAttribute('name'),
                'nights' => (int) $row->getAttribute('nights'),
                'share' => $companyShares[$cIdx] ?? 0,
                'room_total' => (string) BigDecimal::of((string) $row->getAttribute('room_total'))->toScale(2),
            ];
        }

        return [
            'total_nights' => $totalNights,
            'by_source' => $bySource,
            'by_type' => $byType,
            'by_company' => $byCompany,
        ];
    }
}
