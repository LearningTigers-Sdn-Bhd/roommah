<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Data\Events\EventRowData;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Events\EventStatus;
use App\Enums\Folio\FolioStatus;
use App\Models\Companies\Company;
use App\Models\Events\Event;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Support\Input;
use App\Support\SearchPattern;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The Events list of one property: search (number, name, payer), status and month filters from the URL, soonest first.
 * The month filter keeps events whose dates overlap the month, counted from the business date. Each folio balance comes
 * from one sub-query, so the page runs a constant number of queries.
 */
final class EventDirectory
{
    public const int PER_PAGE = 25;

    public const string DEFAULT_PERIOD = 'this_month';

    /** @var list<string> */
    public const array PERIODS = ['this_month', 'next_month', 'last_month', 'all'];

    public function __construct(private readonly PropertyBusinessDate $businessDate) {}

    /** @return array{search: string, status: string, period: string} */
    public function filters(Request $request): array
    {
        $raw = $request->query('filter');
        $filter = is_array($raw) ? $raw : [];
        $period = Input::text($filter['period'] ?? null);
        $status = Input::text($filter['status'] ?? null);

        return [
            'search' => Input::text($filter['search'] ?? null),
            'status' => EventStatus::tryFrom($status) === null ? '' : $status,
            'period' => in_array($period, self::PERIODS, true) ? $period : self::DEFAULT_PERIOD,
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public function periodOptions(): array
    {
        return [
            ['value' => 'this_month', 'label' => __('This month')],
            ['value' => 'next_month', 'label' => __('Next month')],
            ['value' => 'last_month', 'label' => __('Last month')],
            ['value' => 'all', 'label' => __('All dates')],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public function statusOptions(): array
    {
        return array_map(
            static fn (EventStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            EventStatus::cases(),
        );
    }

    /** @return LengthAwarePaginator<int, EventRowData> */
    public function paginate(Property $property, Request $request): LengthAwarePaginator
    {
        $filters = $this->filters($request);
        $month = $this->monthOf($property, $filters['period']);
        $balance = FolioLine::query()
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->selectRaw('COALESCE(SUM(folio_lines.amount), 0)::numeric(14, 2)')
            ->whereColumn('folios.event_id', 'events.id')
            ->whereColumn('folios.property_id', 'events.property_id')
            ->where('folios.status', '<>', FolioStatus::Voided->value);

        return Event::query()
            ->where('events.property_id', $property->id)
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $pattern = SearchPattern::contains($filters['search']);
                $query->where(fn (Builder $query) => $query
                    ->where('events.number', 'ilike', $pattern)
                    ->orWhere('events.name', 'ilike', $pattern)
                    ->orWhereHas('payerGuest', fn (Builder $guest) => $guest->where('full_name', 'ilike', $pattern))
                    ->orWhereHas('payerCompany', fn (Builder $company) => $company->where('name', 'ilike', $pattern)));
            })
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('events.status', $filters['status']))
            ->when($month !== null, fn (Builder $query) => $query
                ->where('events.starts_on', '<=', $month[1]->toDateString())
                ->where('events.ends_on', '>=', $month[0]->toDateString()))
            ->select('events.*')
            ->selectSub($balance, 'balance')
            ->with(['payerGuest:id,full_name', 'payerCompany:id,name'])
            ->orderBy('events.starts_on')
            ->orderBy('events.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Event $event): EventRowData => EventRowData::fromModel($event, (string) ($event->getAttribute('balance') ?? '0.00')));
    }

    /** @return list<array{id: int, name: string}> */
    public function companyOptions(Property $property): array
    {
        return array_values(Company::query()->where('property_id', $property->id)->where('status', CompanyStatus::Active)
            ->orderBy('name')->get(['id', 'name'])
            ->map(static fn (Company $company): array => ['id' => $company->id, 'name' => $company->name])->all());
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    private function monthOf(Property $property, string $period): ?array
    {
        $today = $this->businessDate->date($property);
        $month = match ($period) {
            'next_month' => $today->startOfMonth()->addMonth(),
            'last_month' => $today->startOfMonth()->subMonth(),
            'all' => null,
            default => $today->startOfMonth(),
        };

        return $month === null ? null : [$month, $month->endOfMonth()];
    }
}
