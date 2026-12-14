<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Models\Platform\Partner;
use App\Models\Property\Property;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class PartnerProperties
{
    /** @return LengthAwarePaginator<int, Property> */
    public function list(Partner $partner): LengthAwarePaginator
    {
        return $partner->properties()->orderBy('name')->orderBy('id')
            ->paginate(30, ['id', 'code', 'name', 'status']);
    }

    public function detail(Partner $partner, string $code): Property
    {
        return $partner->properties()->where('code', Str::upper(trim($code)))->firstOrFail();
    }
}
