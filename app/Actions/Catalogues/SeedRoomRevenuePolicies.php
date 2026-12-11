<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Property\Property;
use App\Services\Catalogues\CataloguePresets;
use Illuminate\Support\Facades\DB;

final class SeedRoomRevenuePolicies
{
    public function __construct(
        private CataloguePresets $presets,
    ) {}

    /**
     * Create the four room revenue policies as Free with English and Malay default text.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            foreach (SystemTransactionCode::policyCases() as $code) {
                $defaults = $this->presets->policyDefaults($code);

                $property->roomRevenuePolicies()->firstOrCreate(
                    ['code' => $code->value],
                    [
                        'charge_mode' => PolicyChargeMode::Free,
                        'applies_to' => $defaults['scope'],
                        'own_taxes' => false,
                        'text_en' => $defaults['textEn'],
                        'text_ms' => $defaults['textMs'],
                    ],
                );
            }
        });
    }
}
