<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Data\Platform\PartnerData;
use App\Enums\Platform\PartnerStatus;
use App\Models\Platform\Partner;
use App\Support\SearchPattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class PartnerDirectory
{
    /** @return list<array{id: int, name: string}> */
    public function activeOptions(): array
    {
        return array_values(Partner::query()->where('status', PartnerStatus::Active)
            ->orderBy('name')->orderBy('id')->get(['id', 'name'])
            ->map(static fn (Partner $partner): array => ['id' => $partner->id, 'name' => $partner->name])->all());
    }

    /** @return list<array{id: int, name: string}> */
    public function propertyFilters(): array
    {
        // Suspended partners can still have properties assigned to them.
        return array_values(Partner::query()->whereHas('properties')
            ->orderBy('name')->orderBy('id')->get(['id', 'name'])
            ->map(static fn (Partner $partner): array => ['id' => $partner->id, 'name' => $partner->name])->all());
    }

    /** @return LengthAwarePaginator<int, PartnerData> */
    public function __invoke(?string $search = null, ?string $status = null, int $perPage = 25): LengthAwarePaginator
    {
        return $this->matching($search)->when($status, fn (Builder $query) => $query->where('status', $status))
            ->with(['user:id,email', 'invitation'])->withCount('properties')
            ->orderBy('name')->orderBy('id')->paginate($perPage)->withQueryString()->through(PartnerData::fromPartner(...));
    }

    /** @return array<string, int> Counts before the status filter, keyed by status. */
    public function statusCounts(?string $search = null): array
    {
        return $this->matching($search)->toBase()->select('status')->selectRaw('count(*) as total')
            ->groupBy('status')->pluck('total', 'status')->map(static fn (mixed $total): int => (int) $total)->all();
    }

    /** @return Builder<Partner> */
    private function matching(?string $search): Builder
    {
        return Partner::query()->when($search, function (Builder $query, string $term): void {
            $like = SearchPattern::contains($term);
            $query->where(fn (Builder $match) => $match->where('name', 'ilike', $like)
                ->orWhereHas('user', fn (Builder $user) => $user->where('email', 'ilike', $like))
                ->orWhereHas('invitation', fn (Builder $invitation) => $invitation->where('email', 'ilike', $like)));
        });
    }
}
