<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Reports\ReportGroup;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The group tab of Booking performance: the table column and label, the join it needs, and the label of the row that
 * holds the units with no value in it.
 */
final readonly class BookingPerformanceGrouping
{
    public function __construct(
        public string $column,
        public string $table,
        public string $noneLabel,
    ) {}

    public static function for(ReportGroup $group): self
    {
        return match ($group) {
            ReportGroup::RoomType => new self('room_type_id', 'room_types', __('No room type')),
            ReportGroup::Source => new self('booking_source_id', 'booking_sources', __('No source')),
            ReportGroup::RatePlan => new self('rate_plan_id', 'rate_plans', __('No rate plan')),
            ReportGroup::Status => new self('status', '', __('No status')),
            default => new self('booked', '', __('No date')),
        };
    }

    /**
     * @param  list<mixed>  $keys
     * @return array<array-key, string>
     */
    public function labels(Property $property, array $keys): array
    {
        if ($this->table !== '') {
            return DB::table($this->table)->where('property_id', $property->id)
                ->whereIn('id', $keys)->pluck('name', 'id')->all();
        }

        $labels = [];
        foreach ($keys as $key) {
            $labels[$key] = $this->column === 'status'
                ? UnitStatus::from($key)->label()
                : CarbonImmutable::parse($key)->format('j M Y');
        }

        return $labels;
    }
}
