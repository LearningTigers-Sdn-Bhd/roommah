<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Data\Platform\PartnerData;
use App\Models\Platform\Partner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class PartnerDirectory
{
    /** @return LengthAwarePaginator<int, PartnerData> */
    public function __invoke(): LengthAwarePaginator
    {
        return Partner::query()->with(['user:id,email', 'invitation'])->withCount('properties')
            ->orderBy('name')->orderBy('id')->paginate(30)->through(PartnerData::fromPartner(...));
    }
}
