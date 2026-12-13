<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

use App\Enums\FrontDesk\PerformancePreset;
use Carbon\CarbonImmutable;

/**
 * Resolves Dashboard Performance date ranges and comparison windows from the property business date.
 */
final readonly class PerformancePeriod
{
    public function __construct(
        public ?PerformancePreset $preset,
        public ?string $month,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public CarbonImmutable $previousFrom,
        public CarbonImmutable $previousTo,
        public bool $groupsByMonth,
    ) {}

    public static function fromRequest(
        mixed $period,
        mixed $month,
        CarbonImmutable $businessDate,
        ?CarbonImmutable $earliest = null,
    ): self {
        $picked = is_string($month) ? self::pickedMonth($month, $businessDate, $earliest) : null;

        if ($picked !== null) {
            return self::wholeMonth(null, $picked);
        }

        $preset = is_string($period) ? PerformancePreset::tryFrom($period) : null;

        return self::forPreset($preset ?? PerformancePreset::default(), $businessDate);
    }

    public static function forPreset(PerformancePreset $preset, CarbonImmutable $date): self
    {
        $date = $date->startOfDay();

        return match ($preset) {
            PerformancePreset::SevenDays => self::lastDays($preset, $date, 7),
            PerformancePreset::ThirtyDays => self::lastDays($preset, $date, 30),
            PerformancePreset::Month => self::monthToDate($date),
            PerformancePreset::LastMonth => self::wholeMonth($preset, $date->startOfMonth()->subMonthNoOverflow()),
            PerformancePreset::TwelveMonths => new self(
                $preset,
                null,
                $date->startOfMonth()->subMonthsNoOverflow(11),
                $date,
                $date->startOfMonth()->subMonthsNoOverflow(11)->subYear(),
                $date->subYearNoOverflow(),
                true,
            ),
        };
    }

    /**
     * @return list<string> `Y-m`, newest first
     */
    public static function pickableMonths(CarbonImmutable $businessDate, ?CarbonImmutable $earliest): array
    {
        if ($earliest === null) {
            return [];
        }

        $months = [];
        $last = $businessDate->startOfMonth()->subMonthNoOverflow();

        for ($cursor = $last; $cursor->gte($earliest->startOfMonth()); $cursor = $cursor->subMonthNoOverflow()) {
            $months[] = $cursor->format('Y-m');
        }

        return $months;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset?->value,
            'month' => $this->month,
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'previous_from' => $this->previousFrom->toDateString(),
            'previous_to' => $this->previousTo->toDateString(),
            'groups_by_month' => $this->groupsByMonth,
        ];
    }

    private static function pickedMonth(string $value, CarbonImmutable $businessDate, ?CarbonImmutable $earliest): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) !== 1 || $earliest === null) {
            return null;
        }

        $month = CarbonImmutable::createFromFormat('!Y-m', $value);

        if ($month === null || $month->gte($businessDate->startOfMonth()) || $month->lt($earliest->startOfMonth())) {
            return null;
        }

        return $month;
    }

    private static function lastDays(PerformancePreset $preset, CarbonImmutable $date, int $days): self
    {
        $from = $date->subDays($days - 1);

        return new self($preset, null, $from, $date, $from->subDays($days), $from->subDay(), false);
    }

    private static function monthToDate(CarbonImmutable $date): self
    {
        $from = $date->startOfMonth();
        $previousFrom = $from->subMonthNoOverflow();

        return new self(
            PerformancePreset::Month,
            null,
            $from,
            $date,
            $previousFrom,
            $previousFrom->addDays($date->day - 1)->min($previousFrom->endOfMonth()->startOfDay()),
            false,
        );
    }

    private static function wholeMonth(?PerformancePreset $preset, CarbonImmutable $month): self
    {
        $previousFrom = $month->subMonthNoOverflow();

        return new self(
            $preset,
            $preset === null ? $month->format('Y-m') : null,
            $month,
            $month->endOfMonth()->startOfDay(),
            $previousFrom,
            $previousFrom->endOfMonth()->startOfDay(),
            false,
        );
    }
}
