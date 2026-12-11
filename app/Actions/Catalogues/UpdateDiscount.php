<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateDiscount
{
    public function __construct(private RecordTransactionCodeVersion $recordVersion) {}

    /**
     * Save a discount and its own adjustment code. A reactivated discount returns at the end.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(User $actor, Discount $discount, array $attributes): bool
    {
        try {
            return DB::transaction(fn (): bool => $this->save($actor, $discount, $attributes));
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
     * @param  array<string, mixed>  $attributes
     */
    private function save(User $actor, Discount $discount, array $attributes): bool
    {
        $property = Property::query()->lockForUpdate()->findOrFail($discount->property_id);
        $discount = Discount::query()->lockForUpdate()->findOrFail($discount->id);
        $transactionCode = TransactionCode::query()->lockForUpdate()->findOrFail($discount->transaction_code_id);

        [$attributes, $selectedCodeIds] = $this->normalize($attributes);
        $currentCodeIds = $discount->selectedTransactionCodes()
            ->pluck('transaction_codes.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->sort()
            ->values()
            ->all();
        sort($selectedCodeIds);

        if (! $discount->active && $attributes['active']) {
            $attributes['position'] = ((int) $property->discounts()->active()->max('position')) + 1;
        }

        $code = $attributes['code'] ?? null;
        unset($attributes['code'], $attributes['transaction_code_ids']);
        $discount->fill($attributes);

        $transactionCode->name = $discount->name;
        $transactionCode->active = $discount->active;
        if ($code !== null) {
            $transactionCode->code = $code;
        }

        $changes = array_keys([...$transactionCode->getDirty(), ...$discount->getDirty()]);
        if ($selectedCodeIds !== $currentCodeIds) {
            $changes[] = 'transaction_code_ids';
        }

        if ($changes === []) {
            return true;
        }

        ($this->recordVersion)($actor, $transactionCode);
        $transactionCode->save();
        $discount->save();
        $discount->selectedTransactionCodes()->sync($selectedCodeIds);

        activity()
            ->performedOn($discount)
            ->causedBy($actor)
            ->event('discount.updated')
            ->withProperties(['property_id' => $discount->property_id, 'changed' => array_values(array_unique($changes))])
            ->tap(fn ($activity) => $activity->property_id = $discount->property_id)
            ->log('Discount updated');

        return true;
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
}
