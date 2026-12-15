<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Models\Property\Property;
use Closure;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final class FolioReadSnapshot
{
    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function run(Property $property, Closure $read): mixed
    {
        if (DB::transactionLevel() > 0) {
            return $read();
        }

        // Pennant saves a flag the first time it is read, which a read-only transaction refuses.
        Feature::for($property)->loadAll();

        return DB::transaction(static function () use ($read): mixed {
            // See each charge as either posted or scheduled across all reads.
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');

            return $read();
        });
    }
}
