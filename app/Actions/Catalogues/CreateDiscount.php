<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\Discount;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateDiscount
{
    /**
     * Add a discount with its own adjustment code at the end of the active list.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes): Discount
    {
        try {
            return DB::transaction(function () use ($property, $actor, $attributes): Discount {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);
                [$attributes, $selectedCodeIds] = $this->normalize($attributes);

                $transactionCode = $property->transactionCodes()->create([
                    'system_key' => null,
                    'code' => $attributes['code'],
                    'name' => $attributes['name'],
                    'kind' => TransactionKind::Adjustment,
                    'category' => TransactionCategory::Discount,
                    'gl_account_code' => null,
                    'is_system' => false,
                    'active' => $attributes['active'],
                ]);

                unset($attributes['code'], $attributes['transaction_code_ids']);
                $discount = new Discount($attributes);
                $discount->property_id = $property->id;
                $discount->transaction_code_id = $transactionCode->id;
                $discount->position = ((int) $property->discounts()->active()->max('position')) + 1;
                $discount->save();
                $discount->selectedTransactionCodes()->sync($selectedCodeIds);

                activity()
                    ->performedOn($discount)
                    ->causedBy($actor)
                    ->event('discount.created')
                    ->withProperties([
                        'property_id' => $property->id,
                        'name' => $discount->name,
                        'code' => $transactionCode->code,
                    ])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Discount created');

                return $discount;
            });
        } catch (QueryException $exception) {
            throw $this->duplicateField($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: array<string, mixed>, 1: list<int>}
     */
    private function normalize(array $attributes): array
    {
        $attributes['allow_override'] = $attributes['type'] === DiscountType::Fixed->value
            ? (bool) ($attributes['allow_override'] ?? false)
            : $attributes['type'] === DiscountType::Open->value;

        if ($attributes['type'] === DiscountType::Open->value) {
            $attributes['value'] = null;
        }

        $selectedCodeIds = $attributes['scope'] === DiscountScope::Selected->value
            ? array_values(array_map(static fn (mixed $id): int => (int) $id, (array) ($attributes['transaction_code_ids'] ?? [])))
            : [];

        return [$attributes, $selectedCodeIds];
    }

    private function duplicateField(QueryException $exception): ValidationException|QueryException
    {
        if ($exception->getCode() !== '23505') {
            return $exception;
        }

        return ValidationException::withMessages([
            'name' => __('This name or code was just taken. Reload and try again.'),
        ]);
    }
}
