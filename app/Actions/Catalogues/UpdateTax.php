<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\TaxRateType;
use App\Models\Catalogues\Tax;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateTax
{
    public function __construct(private RecordTransactionCodeVersion $recordVersion) {}

    /**
     * Save what the tax is. Which charges it applies to is edited elsewhere.
     *
     * @param  array{name: string, code: string, rate_type: string, rate: string, bed_rate?: string|null, is_inclusive: bool, foreign_guests_only: bool, collect_at_check_in: bool, can_be_waived: bool, registration_number?: string|null, enabled: bool}  $attributes
     */
    public function __invoke(User $actor, Tax $tax, array $attributes): bool
    {
        try {
            return DB::transaction(fn (): bool => $this->save($actor, $tax, $attributes));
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
    private function save(User $actor, Tax $tax, array $attributes): bool
    {
        $tax = Tax::query()->with('transactionCode')->lockForUpdate()->findOrFail($tax->id);
        $tax->fill([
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

        $changes = $tax->getDirty();
        $postingCode = $tax->transactionCode;
        $postingCode->name = $tax->name;

        // Disabling a tax never archives its posting code; a system tax keeps its code.
        if (! $postingCode->is_system) {
            $postingCode->code = 'TAX_'.$tax->code;
        }

        $postingCodeChanges = $postingCode->getDirty();

        if ($changes === [] && $postingCodeChanges === []) {
            return false;
        }

        ($this->recordVersion)($actor, $postingCode);
        $tax->save();
        $postingCode->save();

        activity()
            ->performedOn($tax)
            ->causedBy($actor)
            ->event('tax.updated')
            ->withProperties([
                'property_id' => $tax->property_id,
                'changed' => array_keys($changes),
            ])
            ->tap(fn ($activity) => $activity->property_id = $tax->property_id)
            ->log('Tax updated');

        return true;
    }
}
