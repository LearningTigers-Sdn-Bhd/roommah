<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The arrival dates a guest can book online: from today, at the property, to at most 6 months ahead. Curlec's normal
 * refunds fail on older payments.
 */
final class BookingWindow
{
    public const int MONTHS_AHEAD = 6;

    public function __construct(private PropertyToday $propertyToday) {}

    public function contains(Property $property, CarbonInterface $arrival): bool
    {
        return $this->containsFrom($this->propertyToday->date($property), $arrival);
    }

    public function containsFrom(CarbonImmutable $today, CarbonInterface $arrival): bool
    {
        $date = $arrival->toDateString();

        return $date >= $today->toDateString() && $date <= $today->addMonthsNoOverflow(self::MONTHS_AHEAD)->toDateString();
    }

    public function today(Property $property): string
    {
        return $this->propertyToday->date($property)->toDateString();
    }
}
