<?php

declare(strict_types=1);

namespace App\Services\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use App\Support\Input;
use Illuminate\Database\Eloquent\Builder;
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

    public const string CONTACT_NO_EMAIL = 'no_email';

    public const string CONTACT_NO_PHONE = 'no_phone';

    public const string CONTACT_MISSING = 'missing';

    /** @var list<string> */
    private const array ALLOWED_SORTS = ['full_name', 'created_at', 'email', 'phone', 'nationality'];

    public function __construct(
        private CountryOptions $countryOptions,
    ) {}

    /**
     * @return array{search: string, status: string, tag: string, contact: string}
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
     * @return LengthAwarePaginator<int, Guest>
     */
    public function paginate(Property $property, Request $request): LengthAwarePaginator
    {
        $filters = $this->filters($request);
        $sort = $this->resolveSort($request);
        $anonymized = $filters['status'] === self::STATUS_ANONYMIZED;

        $query = Guest::query()
            ->where('guests.property_id', $property->id)
            ->notMerged()
            ->when(
                $anonymized,
                static fn (Builder $q) => $q->whereNotNull('guests.anonymized_at'),
                static fn (Builder $q) => $q->whereNull('guests.anonymized_at'),
            )
            ->when($filters['search'] !== '', fn (Builder $q) => $q->matchingText($filters['search']))
            ->when($filters['status'] !== '', fn (Builder $q) => $this->applyStatus($q, $filters['status']))
            ->when($filters['tag'] !== '', fn (Builder $q) => $this->applyTag($q, $property, $filters['tag']))
            ->when($filters['contact'] !== '', fn (Builder $q) => $this->applyContact($q, $filters['contact']));

        $this->applySort($query, $sort);

        return $query
            ->with('tags')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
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
}
