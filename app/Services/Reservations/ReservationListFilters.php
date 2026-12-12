<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\Reservations\BuiltinReservationView;
use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\ReservationStatus;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationView;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Parses URL filters and an open ReservationView against the property's business date.
 * Unknown sort values silently fall back to the view's default sort.
 */
final class ReservationListFilters
{
    public const string STAY_ALL = 'all';

    public const string ANY = 'any';

    public const array ALLOWED_SORTS = [
        'arrival', '-arrival',
        'departure', '-departure',
        'reference', '-reference',
        'total', '-total',
        'balance', '-balance',
        'booked', '-booked',
    ];

    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private ReservationViews $views,
    ) {}

    public function businessDate(Property $property): CarbonImmutable
    {
        return $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);
    }

    public function fromRequest(Property $property, Request $request, ?ReservationView $view = null): ReservationListFiltersData
    {
        $tabInput = $request->input('filter.tab');
        $openView = $view ?? $this->views->resolveOpen($property, is_string($tabInput) ? $tabInput : null);
        $today = $this->businessDate($property);

        if ($openView->rule->isMovement()) {
            $day = $this->parseDate($request->input('filter.day')) ?? $today->addDays($openView->date_offset_days ?? 0)->toDateString();
            $stayMode = 'default';
            $from = $day;
            $to = $day;
        } else {
            ['mode' => $stayMode, 'from' => $from, 'to' => $to] = $this->resolveStayRange($request, $openView, $today);
        }

        $movement = $request->input('filter.movement');
        $showsEveryone = match ($movement) {
            'all' => true,
            'todo' => false,
            default => $openView->shows_everyone,
        };

        $statusInput = $request->input('filter.status');
        $status = $statusInput === self::ANY
            ? null
            : (is_string($statusInput) ? ReservationStatus::tryFrom($statusInput) ?? $openView->status : $openView->status);

        $remarkInput = $request->input('filter.remark');
        $remarkKind = $remarkInput === self::ANY
            ? null
            : (is_string($remarkInput) ? RemarkKind::tryFrom($remarkInput) ?? $openView->remark_kind : $openView->remark_kind);

        $sortInput = $request->input('sort');
        $sort = is_string($sortInput) && in_array($sortInput, self::ALLOWED_SORTS, true)
            ? $sortInput
            : (in_array($openView->sort, self::ALLOWED_SORTS, true) ? $openView->sort : 'arrival');

        $searchInput = $request->input('filter.search');
        $search = is_string($searchInput) && trim($searchInput) !== '' ? trim($searchInput) : null;

        return new ReservationListFiltersData(
            tab: $openView->key(),
            rule: $openView->rule,
            stayMode: $stayMode,
            from: $from,
            to: $to,
            showsEveryone: $showsEveryone,
            sort: $sort,
            status: $status,
            excludeCancelled: $openView->builtin_key === BuiltinReservationView::Diet && $status === null,
            bookingSourceId: $this->resolveIdFilter($request->input('filter.source'), $openView->booking_source_id),
            companyId: $this->resolveIdFilter($request->input('filter.company'), $openView->company_id),
            salesPersonId: $this->resolveIdFilter($request->input('filter.sales_person'), $openView->sales_person_id),
            marketSegmentId: $this->resolveIdFilter($request->input('filter.segment'), $openView->market_segment_id),
            remarkKind: $remarkKind,
            search: $search,
        );
    }

    /**
     * @return array{mode: string, from: ?string, to: ?string}
     */
    private function resolveStayRange(Request $request, ReservationView $view, CarbonImmutable $today): array
    {
        $defaultFrom = $view->date_offset_days === null ? null : $today->addDays($view->date_offset_days);
        $default = [
            'mode' => $defaultFrom === null ? self::STAY_ALL : 'default',
            'from' => $defaultFrom?->toDateString(),
            'to' => $defaultFrom === null || $view->date_span_days === null
                ? null
                : $defaultFrom->addDays($view->date_span_days - 1)->toDateString(),
        ];

        $value = $request->input('filter.stay');

        if (! is_string($value) || $value === '') {
            return $default;
        }

        if ($value === self::STAY_ALL) {
            return ['mode' => self::STAY_ALL, 'from' => null, 'to' => null];
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})?_(\d{4}-\d{2}-\d{2})?$/', $value, $match) !== 1) {
            return $default;
        }

        $from = ($match[1] ?? '') !== '' ? $this->parseDate($match[1]) : null;
        $to = ($match[2] ?? '') !== '' ? $this->parseDate($match[2]) : null;

        if ($from === null && $to === null) {
            return $default;
        }

        return ['mode' => 'custom', 'from' => $from, 'to' => $to];
    }

    private function resolveIdFilter(mixed $input, ?int $default): ?int
    {
        if ($input === self::ANY) {
            return null;
        }

        $parsed = filter_var($input, FILTER_VALIDATE_INT);

        return ($parsed !== false && $parsed > 0) ? $parsed : $default;
    }

    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) !== 1) {
            return null;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? $value : null;
    }
}
