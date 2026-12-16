<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Data\Platform\PartnerData;
use App\Enums\Platform\PartnerStatus;
use App\Models\Platform\Partner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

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
    public function __invoke(): LengthAwarePaginator
    {
        return Partner::query()->with(['user:id,email', 'invitation'])->withCount('properties')
            ->orderBy('name')->orderBy('id')->paginate(30)->through(PartnerData::fromPartner(...));
    }
}
