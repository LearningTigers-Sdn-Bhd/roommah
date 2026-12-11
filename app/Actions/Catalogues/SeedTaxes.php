<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Services\Catalogues\CataloguePresets;
use Illuminate\Support\Facades\DB;

final class SeedTaxes
{
    public function __construct(
        private CataloguePresets $presets,
    ) {}

    /**
     * Create disabled country tax presets linked to the five room revenue codes.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $roomRevenueCodeIds = $property->transactionCodes()
                ->whereIn('system_key', SystemTransactionCode::roomRevenueKeys())
                ->pluck('id')
                ->all();

            foreach ($this->presets->taxes((string) $property->country_code) as $preset) {
                $postingCode = $property->transactionCodes()
                    ->where('system_key', $preset['systemCode']->value)
                    ->first();

                if ($postingCode === null) {
                    continue;
                }

                if ($property->taxes()->where('transaction_code_id', $postingCode->id)->exists()) {
                    continue;
                }

                $nameOrCodeTaken = $property->taxes()
                    ->where(static function ($query) use ($preset): void {
                        $query->whereRaw('lower(name) = ?', [mb_strtolower($preset['name'])])
                            ->orWhereRaw('lower(code) = ?', [mb_strtolower($preset['code'])]);
                    })
                    ->exists();

                if ($nameOrCodeTaken) {
                    continue;
                }

                $tax = new Tax([
                    'name' => $preset['name'],
                    'code' => $preset['code'],
                    'rate_type' => $preset['rateType'],
                    'rate' => $preset['rate'],
                    'bed_rate' => null,
                    'is_inclusive' => false,
                    'foreign_guests_only' => $preset['foreignGuestsOnly'],
                    'collect_at_check_in' => $preset['collectAtCheckIn'],
                    'can_be_waived' => $preset['canBeWaived'],
                    'registration_number' => null,
                    'enabled' => false,
                ]);
                $tax->property_id = $property->id;
                $tax->transaction_code_id = $postingCode->id;
                $tax->save();

                if ($roomRevenueCodeIds !== []) {
                    $tax->applicableTransactionCodes()->syncWithoutDetaching($roomRevenueCodeIds);
                }
            }
        });
    }
}
