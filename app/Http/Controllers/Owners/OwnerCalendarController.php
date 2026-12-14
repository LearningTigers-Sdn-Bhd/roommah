<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Services\Owners\OwnerCalendar;
use App\Services\Owners\OwnerStatementDirectory;
use App\Services\Owners\OwnerStatementMonth;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerCalendarController extends OwnerPortalController
{
    private const int MONTHS_BACK = 24;

    private const int MONTHS_AHEAD = 12;

    public function show(Request $request, OwnerStatementDirectory $directory, OwnerCalendar $calendar): Response
    {
        $today = $this->today($request, $directory);
        $requested = $request->query('month');
        $month = $requested === null ? $today->startOfMonth() : OwnerStatementMonth::parse($requested);

        abort_if($month === null || $month->lessThan($today->startOfMonth()->subMonths(self::MONTHS_BACK)) || $month->greaterThan($today->startOfMonth()->addMonths(self::MONTHS_AHEAD)), 404);

        return Inertia::render('owner/calendar', [
            'month' => $month->format('Y-m'),
            'days' => array_map(static fn ($day): string => $day->toDateString(), iterator_to_array(CarbonPeriodImmutable::create($month, $month->endOfMonth()->startOfDay()), false)),
            'rows' => $calendar->month($this->scope($request), $month),
            'today' => $today->toDateString(),
        ]);
    }
}
