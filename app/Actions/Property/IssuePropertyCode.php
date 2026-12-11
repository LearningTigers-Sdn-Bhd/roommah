<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class IssuePropertyCode
{
    /**
     * Issue the next property code for a prefix, starting at 1101 (e.g. RH1101).
     * Call inside the transaction creating the property so rollbacks never skip numbers.
     */
    public function __invoke(string $prefix = Property::CODE_PREFIX): string
    {
        /** @var object{last_number: int|string} $row */
        $row = DB::selectOne(
            'INSERT INTO property_code_counters (prefix, last_number) VALUES (?, 1101)
            ON CONFLICT (prefix) DO UPDATE SET last_number = property_code_counters.last_number + 1
            RETURNING last_number',
            [$prefix],
        );

        return $prefix.$row->last_number;
    }
}
