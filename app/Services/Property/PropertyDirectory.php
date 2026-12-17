<?php

declare(strict_types=1);

namespace App\Services\Property;

use App\Data\Property\PropertySummaryData;
use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Models\Platform\Partner;
use App\Models\Property\Property;
use App\Support\SearchPattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Admin property directory with safe search, allowlisted filters and sorts.
 */
final class PropertyDirectory
{
    public const int PER_PAGE = 25;

    /** @var list<string> */
    private const array ALLOWED_SORTS = ['code', 'name', 'created_at'];

    public function __construct(private readonly DirectoryOwnerNames $owners) {}

    /** @return array{properties: LengthAwarePaginator<int, Property>, counts: array<string, int>} */
    public function paginate(
        ?string $search = null,
        ?string $status = null,
        ?string $type = null,
        ?string $sort = null,
        ?string $partner = null,
        int $perPage = self::PER_PAGE,
    ): array {
        $query = Property::query();

        if ($search !== null && trim($search) !== '') {
            $this->applySearch($query, trim($search));
        }

        if ($type !== null && PropertyType::tryFrom($type) !== null) {
            $query->where('type', $type);
        }
        if ($partner === 'direct') {
            $query->whereNull('partner_id');
        } elseif ($partner !== null) {
            $query->where('partner_id', $partner);
        }

        // Count before filtering by status so every tab reflects the same search.
        $counts = (clone $query)->toBase()->selectRaw('status, count(*) as total')
            ->groupBy('status')->pluck('total', 'status')->all();
        $total = array_sum($counts);
        if ($status !== null && PropertyStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
            $total = $counts[$status] ?? 0;
        }

        $this->applySort($query, $sort);
        $query->select(['properties.id', 'code', 'name', 'type', 'status', 'city', 'country_code', 'created_at'])->addSelect([
            'owner_name' => $this->owners->firstNameForDirectory(),
            'partner_name' => Partner::query()->select('name')->whereColumn('partners.id', 'properties.partner_id'),
        ]);

        $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($total / $perPage)));

        return ['properties' => $query->paginate($perPage, page: $page, total: $total)->withQueryString(), 'counts' => $counts];
    }

    /** @return Collection<int, Property> */
    public function suggest(string $search): Collection
    {
        $query = Property::query();
        $this->applySearch($query, $search);

        return $query->orderBy('name')->orderBy('id')->limit(10)->get(['id', 'code', 'name']);
    }

    /** @return list<PropertySummaryData> */
    public function ungrouped(): array
    {
        return array_values(Property::query()->whereNull('property_group_id')
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'code', 'name', 'status'])
            ->map(PropertySummaryData::fromProperty(...))->all());
    }

    /**
     * @param  Builder<Property>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        if (preg_match('/^[A-Za-z]{2}[0-9]{4,}$/', $search) === 1) {
            $query->where('code', Str::upper($search));

            return;
        }

        $pattern = SearchPattern::contains($search);

        $query->where(function (Builder $nested) use ($pattern): void {
            $nested
                ->whereRaw('name ILIKE ?', [$pattern])
                ->orWhereRaw('city ILIKE ?', [$pattern]);
        });
    }

    /**
     * @param  Builder<Property>  $query
     */
    private function applySort(Builder $query, ?string $sort): void
    {
        if ($sort === null || $sort === '') {
            $query->orderByDesc('created_at')->orderByDesc('id');

            return;
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, self::ALLOWED_SORTS, true)) {
            $query->orderByDesc('created_at')->orderByDesc('id');

            return;
        }

        $query->orderBy($column, $direction)->orderBy('id', $direction);
    }
}
