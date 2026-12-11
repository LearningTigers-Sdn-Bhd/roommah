<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Models\Property\Property;
use App\Services\Catalogues\CataloguePresets;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SeedTransactionCodes
{
    public function __construct(
        private CataloguePresets $presets,
    ) {}

    /**
     * Create missing system transaction codes for the property's country while keeping every edited row.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $existingCodes = $property->transactionCodes()
                ->pluck('code')
                ->map(static fn (mixed $code): string => (string) $code);

            $existingKeys = $property->transactionCodes()
                ->whereNotNull('system_key')
                ->pluck('system_key')
                ->map(static fn (mixed $key): string => (string) $key)
                ->flip();

            foreach ($this->presets->transactionCodes((string) $property->country_code) as $systemCode) {
                if ($existingKeys->has($systemCode->value)) {
                    continue;
                }

                $code = $this->availableCode($systemCode->code(), $existingCodes);

                $property->transactionCodes()->create([
                    'system_key' => $systemCode->value,
                    'code' => $code,
                    'name' => $this->presets->defaultCodeName($systemCode),
                    'kind' => $systemCode->kind(),
                    'category' => $systemCode->category(),
                    'gl_account_code' => null,
                    'is_system' => true,
                    'active' => true,
                ]);

                $existingCodes->push($code);
                $existingKeys->put($systemCode->value, true);
            }
        });
    }

    /**
     * @param  Collection<int, string>  $existingCodes
     */
    private function availableCode(string $canonicalCode, Collection $existingCodes): string
    {
        if (! $existingCodes->containsStrict($canonicalCode)) {
            return $canonicalCode;
        }

        for ($suffix = 2; ; $suffix++) {
            $candidate = $canonicalCode.'_'.$suffix;

            if (! $existingCodes->containsStrict($candidate)) {
                return $candidate;
            }
        }
    }
}
