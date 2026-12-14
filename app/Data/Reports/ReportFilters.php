<?php

declare(strict_types=1);

namespace App\Data\Reports;

use App\Enums\Reports\ReportGroup;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * The checked filters of a report: the first and last date (`Y-m-d`, both included) and the extra filters that only
 * some reports take. `group` is set only for a report that groups its rows by day or month.
 */
final class ReportFilters extends Data
{
    public function __construct(
        public string $from,
        public string $to,
        public ?ReportGroup $group = null,
    ) {}

    public function days(): int
    {
        return (int) CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) + 1;
    }

    public function isOneDate(): bool
    {
        return $this->from === $this->to;
    }

    /**
     * The first date of a range of at most `$maxDays` days that ends on `to`. A link from a longer range to a shorter
     * report uses it.
     */
    public function clampedFrom(int $maxDays): string
    {
        return $this->days() > $maxDays
            ? CarbonImmutable::parse($this->to)->subDays($maxDays - 1)->toDateString()
            : $this->from;
    }

    /**
     * The filters that go back into the page URL, the exports and the layout preview, without the sort or the page.
     *
     * @return array<string, string>
     */
    public function query(bool $isOneDate): array
    {
        return [
            ...($isOneDate ? ['date' => $this->from] : ['from' => $this->from, 'to' => $this->to]),
            ...($this->group === null ? [] : ['group' => $this->group->value]),
        ];
    }
}
