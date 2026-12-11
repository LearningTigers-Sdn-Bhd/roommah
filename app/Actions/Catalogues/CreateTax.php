<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateTax
{
    /**
     * @param  array{name: string, code: string, rate_type: string, rate: string, bed_rate?: string|null, is_inclusive: bool, foreign_guests_only: bool, collect_at_check_in: bool, can_be_waived: bool, registration_number?: string|null, enabled: bool}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes): Tax
    {
        try {
            return DB::transaction(fn (): Tax => $this->create($property, $actor, $attributes));
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'name' => __('This name or code was just taken. Reload and try again.'),
            ]);
        }
    }

    /**
     * @param  array{name: string, code: string, rate_type: string, rate: string, bed_rate?: string|null, is_inclusive: bool, foreign_guests_only: bool, collect_at_check_in: bool, can_be_waived: bool, registration_number?: string|null, enabled: bool}  $attributes
     */
    private function create(Property $property, User $actor, array $attributes): Tax
    {
        $property = Property::query()->lockForUpdate()->findOrFail($property->id);

        $postingCode = $property->transactionCodes()->create([
            'system_key' => null,
            'code' => 'TAX_'.$attributes['code'],
            'name' => $attributes['name'],
            'kind' => TransactionKind::Tax,
            'category' => TransactionCategory::Tax,
            'is_system' => false,
            'active' => true,
        ]);

        $tax = new Tax([
            'name' => $attributes['name'],
            'code' => $attributes['code'],
            'rate_type' => $attributes['rate_type'],
            'rate' => $attributes['rate'],
            'bed_rate' => $attributes['rate_type'] === TaxRateType::Flat->value ? ($attributes['bed_rate'] ?? null) : null,
            'is_inclusive' => $attributes['is_inclusive'],
            'foreign_guests_only' => $attributes['foreign_guests_only'],
            'collect_at_check_in' => $attributes['collect_at_check_in'],
            'can_be_waived' => $attributes['can_be_waived'],
            'registration_number' => $attributes['registration_number'] ?? null,
            'enabled' => $attributes['enabled'],
        ]);
        $tax->property_id = $property->id;
        $tax->transaction_code_id = $postingCode->id;
        $tax->save();

        activity()
            ->performedOn($tax)
            ->causedBy($actor)
            ->event('tax.created')
            ->withProperties(['property_id' => $property->id, 'name' => $tax->name])
            ->tap(fn ($activity) => $activity->property_id = $property->id)
            ->log('Tax created');

        return $tax;
    }
}
