<?php

declare(strict_types=1);

namespace App\Services\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use App\Services\Guests\Contracts\GuestStayHistory;
use App\Support\Input;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The guest list of one property: search, filters, sorts and pagination from the URL.
 */
final class GuestDirectory
{
    public const int PER_PAGE = 25;

    public const string STATUS_VIP = 'vip';

    public const string STATUS_BLACKLISTED = 'blacklisted';

    public const string STATUS_ANONYMIZED = 'anonymized';

    public const string RETURNING_FIRST = 'first';

    public const string RETURNING_YES = 'returning';

    public const string CONTACT_NO_EMAIL = 'no_email';

    public const string CONTACT_NO_PHONE = 'no_phone';

    public const string CONTACT_MISSING = 'missing';

    /** Sorts that read stay figures, so they need reservation access. */
    private const array FIGURE_SORTS = ['last_visit', 'stays', 'spend'];

    /** @var list<string> */
    private const array ALLOWED_SORTS = ['full_name', 'created_at', 'email', 'phone', 'nationality', 'last_visit', 'stays', 'spend'];

    public function __construct(
        private CountryOptions $countryOptions,
        private GuestStayHistory $stayHistory,
    ) {}

    /**
     * @return array{search: string, status: string, tag: string, contact: string, source: string, returning: string}
     */
    public function filters(Request $request): array
    {
        $raw = $request->query('filter');
        $filter = is_array($raw) ? $raw : [];

        return [
            'search' => Input::text($filter['search'] ?? null),
            'status' => Input::text($filter['status'] ?? null),
            'tag' => Input::text($filter['tag'] ?? null),
            'contact' => Input::text($filter['contact'] ?? null),
            'source' => Input::text($filter['source'] ?? null),
            'returning' => Input::text($filter['returning'] ?? null),
        ];
    }

    public function resolveSort(Request $request): string
    {
        $raw = Input::text($request->query('sort'));

        if ($raw === '') {
            return 'full_name';
        }

        $column = ltrim($raw, '-');

        return in_array($column, self::ALLOWED_SORTS, true) ? $raw : 'full_name';
    }

    /**
     * @param  bool  $withStays  Join stay figures. Only for staff who may view reservations.
     * @return LengthAwarePaginator<int, Guest>
     */
    public function paginate(Property $property, Request $request, bool $withStays = false): LengthAwarePaginator
    {
        $filters = $this->filters($request);
        $sort = $this->resolveSort($request);

        if (! $withStays && in_array(ltrim($sort, '-'), self::FIGURE_SORTS, true)) {
            $sort = 'full_name';
        }

        $query = $this->filtered($property, $filters, $filters['status'], $withStays);

        $this->applySort($query, $sort);

        $guests = $query
            ->with('tags')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        if ($withStays) {
            $sources = $this->stayHistory->latestSources($property, array_values($guests->getCollection()->modelKeys()));

            foreach ($guests->getCollection() as $guest) {
                $guest->setAttribute('latest_source', $sources[$guest->id] ?? null);
            }
        }

        return $guests;
    }

    /**
     * How many guests each status view holds with the other filters applied.
     *
     * @return array<string, int>
     */
    public function statusCounts(Property $property, Request $request, bool $withStays = false): array
    {
        $filters = $this->filters($request);
        $counts = [];

        foreach (['', self::STATUS_VIP, self::STATUS_BLACKLISTED, self::STATUS_ANONYMIZED] as $status) {
            $counts[$status === '' ? 'all' : $status] = $this->filtered($property, $filters, $status, $withStays)->count();
        }

        return $counts;
    }

    /**
     * The whole selection of a bulk action. A missing, merged or foreign id refuses the request.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Guest>
     */
    public function selected(Property $property, array $ids): Collection
    {
        return $property->guests()->notMerged()->orderBy('id')->findOrFail($ids);
    }

    /**
     * @param  array{search: string, status: string, tag: string, contact: string, source: string, returning: string}  $filters
     * @return Builder<Guest>
     */
    private function filtered(Property $property, array $filters, string $status, bool $withStays): Builder
    {
        $anonymized = $status === self::STATUS_ANONYMIZED;

        return Guest::query()
            ->where('guests.property_id', $property->id)
            ->notMerged()
            ->select('guests.*')
            ->when($withStays, fn (Builder $q) => $q
                ->leftJoinSub($this->stayHistory->figures($property), 'guest_stays', 'guest_stays.guest_id', '=', 'guests.id')
                ->addSelect('guest_stays.stays', 'guest_stays.spend', 'guest_stays.last_visit', 'guest_stays.in_house'))
            ->when(
                $anonymized,
                static fn (Builder $q) => $q->whereNotNull('guests.anonymized_at'),
                static fn (Builder $q) => $q->whereNull('guests.anonymized_at'),
            )
            ->when($filters['search'] !== '', fn (Builder $q) => $q->matchingText($filters['search']))
            ->when($status !== '', fn (Builder $q) => $this->applyStatus($q, $status))
            ->when($filters['tag'] !== '', fn (Builder $q) => $this->applyTag($q, $property, $filters['tag']))
            ->when($filters['contact'] !== '', fn (Builder $q) => $this->applyContact($q, $filters['contact']))
            ->when($withStays && ctype_digit($filters['source']), fn (Builder $q) => $q
                ->whereIn('guests.id', $this->stayHistory->guestIdsWithSource($property, (int) $filters['source'])))
            ->when($withStays && $filters['returning'] === self::RETURNING_FIRST, static fn (Builder $q) => $q->where('guest_stays.stays', 1))
            ->when($withStays && $filters['returning'] === self::RETURNING_YES, static fn (Builder $q) => $q->where('guest_stays.stays', '>=', 2));
    }

    /** @return LengthAwarePaginator<int, Guest> */
    public function forDocument(Property $property, string $number, int $page): LengthAwarePaginator
    {
        return $property->guests()
            ->notMerged()
            ->whereNull('anonymized_at')
            ->whereIn('id', GuestIdentityDocument::query()->forNumber($property->id, $number)->select('guest_id'))
            ->with('tags')
            ->orderBy('full_name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE, page: $page);
    }

    /**
     * @param  Builder<Guest>  $query
     */
    private function applyStatus(Builder $query, string $status): void
    {
        match ($status) {
            self::STATUS_VIP => $query->where('guests.is_vip', true),
            self::STATUS_BLACKLISTED => $query->blacklisted(),
            self::STATUS_ANONYMIZED => null,
            default => null,
        };
    }

    /**
     * @param  Builder<Guest>  $query
     */
    private function applyTag(Builder $query, Property $property, string $tag): void
    {
        if (preg_match('/^[0-9]{1,18}$/', $tag) !== 1) {
            $query->whereRaw('1 = 0');

            return;
        }

        $tagId = (int) $tag;

        $query->whereHas(
            'tags',
            static fn (Builder $tags) => $tags
                ->where('tags.id', $tagId)
                ->where('tags.property_id', $property->id),
        );
    }

    /**
     * @param  Builder<Guest>  $query
     */
    private function applyContact(Builder $query, string $contact): void
    {
        $noEmail = static fn (Builder $q) => $q->whereNull('guests.email')->orWhere('guests.email', '');
        $noPhone = static fn (Builder $q) => $q->whereNull('guests.phone')->orWhere('guests.phone', '');

        match ($contact) {
            self::CONTACT_NO_EMAIL => $query->where($noEmail),
            self::CONTACT_NO_PHONE => $query->where($noPhone),
            self::CONTACT_MISSING => $query->where(static fn (Builder $q) => $q->where($noEmail)->orWhere($noPhone)),
            default => null,
        };
    }

    /**
     * @param  Builder<Guest>  $query
     */
    private function applySort(Builder $query, string $sort): void
    {
        $descending = str_starts_with($sort, '-');
        $direction = $descending ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        match ($column) {
            'full_name' => $query->orderBy('guests.full_name', $direction)->orderBy('guests.id'),
            'created_at' => $query->orderBy('guests.created_at', $direction)->orderBy('guests.id'),
            'email' => $query->orderByRaw("NULLIF(lower(guests.email), '') ".($descending ? 'DESC' : 'ASC').' NULLS LAST')
                ->orderBy('guests.full_name')
                ->orderBy('guests.id'),
            'phone' => $query->orderByRaw("NULLIF(guests.phone, '') ".($descending ? 'DESC' : 'ASC').' NULLS LAST')
                ->orderBy('guests.full_name')
                ->orderBy('guests.id'),
            'nationality' => $this->applyNationalitySort($query, $descending),
            'last_visit' => $this->applyFigureSort($query, 'guest_stays.latest_departure', $descending),
            'stays' => $this->applyFigureSort($query, 'guest_stays.stays', $descending),
            'spend' => $this->applyFigureSort($query, 'guest_stays.spend', $descending),
            default => $query->orderBy('guests.full_name')->orderBy('guests.id'),
        };
    }

    /**
     * @param  Builder<Guest>  $query
     */
    private function applyNationalitySort(Builder $query, bool $descending): void
    {
        $codes = array_column($this->countryOptions->options(), 'value');

        $query->orderByRaw(
            'array_position(?::text[], guests.nationality_code) '.($descending ? 'DESC' : 'ASC').' NULLS LAST',
            ['{'.implode(',', $codes).'}'],
        )
            ->orderBy('guests.full_name')
            ->orderBy('guests.id');
    }

    /**
     * Guests with no stays go last in both directions, then by name.
     *
     * @param  Builder<Guest>  $query
     * @param  literal-string  $column
     */
    private function applyFigureSort(Builder $query, string $column, bool $descending): void
    {
        $query->orderByRaw($column.($descending ? ' DESC' : ' ASC').' NULLS LAST')->orderBy('guests.full_name')->orderBy('guests.id');
    }
}
