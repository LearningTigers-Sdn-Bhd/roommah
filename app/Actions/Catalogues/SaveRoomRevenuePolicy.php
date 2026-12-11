<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Catalogues\RoomRevenueTaxIds;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

final class SaveRoomRevenuePolicy
{
    public function __construct(
        private RoomRevenueTaxIds $roomRevenueTaxIds,
    ) {}

    /**
     * Save one policy row, its cancellation steps and the taxes of its code in one transaction.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(Property $property, User $actor, SystemTransactionCode $code, array $attributes): RoomRevenuePolicy
    {
        return DB::transaction(function () use ($property, $actor, $code, $attributes): RoomRevenuePolicy {
            // The Taxes tab locks the property too, so a policy never links a selection that just changed.
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();

            $policy = $property->roomRevenuePolicies()
                ->where('code', $code->value)
                ->lockForUpdate()
                ->first();

            if ($policy === null) {
                throw ActionRefused::because(
                    __('The :policy policy is missing for this property. Run catalogue seeding and try again.', ['policy' => $code->label()]),
                    'policy_missing',
                );
            }

            $transactionCode = $property->transactionCodes()
                ->where('system_key', $code->value)
                ->lockForUpdate()
                ->first();

            if ($transactionCode === null) {
                throw ActionRefused::because(
                    __('The :policy transaction code is missing for this property. Run catalogue seeding and try again.', ['policy' => $code->label()]),
                    'transaction_code_missing',
                );
            }

            $mode = PolicyChargeMode::from((string) $attributes['charge_mode']);
            $scope = PolicyScope::from((string) $attributes['applies_to']);

            if (! in_array($scope, PolicyScope::allowedFor($code), true)) {
                throw ActionRefused::because(
                    __('That charge scope is not allowed for this policy. Choose an allowed scope and try again.'),
                    'invalid_policy_scope',
                );
            }

            $ownTaxes = (bool) ($attributes['own_taxes'] ?? false);
            $isCancellation = $code === SystemTransactionCode::CancellationRevenue;

            $policy->fill([
                'charge_mode' => $mode,
                'amount' => $mode === PolicyChargeMode::FixedAmount && ! $isCancellation ? $this->decimal($attributes['amount']) : null,
                'percent' => $mode === PolicyChargeMode::Percentage && ! $isCancellation ? $this->decimal($attributes['percent']) : null,
                'percent_basis' => $mode === PolicyChargeMode::Percentage ? $attributes['percent_basis'] : null,
                'applies_to' => $scope,
                'own_taxes' => $ownTaxes,
                'text_en' => trim((string) $attributes['text_en']),
                'text_ms' => trim((string) $attributes['text_ms']),
            ]);

            $changes = array_keys($policy->getDirty());
            $steps = $isCancellation && $mode !== PolicyChargeMode::Free ? $this->steps($attributes['steps'] ?? [], $mode) : [];
            $stepsChanged = $isCancellation && $this->savedSteps($policy) !== $steps;

            $taxIds = $ownTaxes
                ? $this->sorted($attributes['tax_ids'] ?? [])
                : $this->roomRevenueTaxIds->forRoom($property);
            $taxesChanged = $this->roomRevenueTaxIds->linkedTo($property, $code) !== $taxIds;

            if ($changes === [] && ! $taxesChanged && ! $stepsChanged) {
                return $policy;
            }

            $policy->save();

            if ($stepsChanged) {
                $policy->steps()->delete();
                $policy->steps()->createMany(array_map(
                    static fn (array $step): array => [...$step, 'property_id' => $property->id],
                    $steps,
                ));
                $policy->unsetRelation('steps');
                $changes[] = 'steps';
            }

            if ($taxesChanged) {
                $transactionCode->applicableTaxes()->sync($taxIds);
                $changes[] = 'tax_ids';
            }

            activity()
                ->performedOn($policy)
                ->causedBy($actor)
                ->event('room_revenue_policy.updated')
                ->withProperties([
                    'property_id' => $property->id,
                    'code' => $code->value,
                    'changed' => $changes,
                    'own_taxes' => $ownTaxes,
                    'tax_ids' => $taxIds,
                    'steps' => $isCancellation ? $steps : null,
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Room revenue policy updated');

            return $policy;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $typed
     * @return list<array{days_before: int, amount: string|null, percent: string|null}>
     */
    private function steps(array $typed, PolicyChargeMode $mode): array
    {
        $steps = array_map(fn (array $step): array => [
            'days_before' => (int) $step['days_before'],
            'amount' => $mode === PolicyChargeMode::FixedAmount ? $this->decimal($step['amount']) : null,
            'percent' => $mode === PolicyChargeMode::Percentage ? $this->decimal($step['percent']) : null,
        ], array_values($typed));
        usort($steps, static fn (array $first, array $second): int => $second['days_before'] <=> $first['days_before']);

        return $steps;
    }

    /**
     * @return list<array{days_before: int, amount: string|null, percent: string|null}>
     */
    private function savedSteps(RoomRevenuePolicy $policy): array
    {
        return array_values($policy->steps()->get()->map(static fn (RoomRevenuePolicyStep $step): array => [
            'days_before' => $step->days_before,
            'amount' => $step->amount,
            'percent' => $step->percent,
        ])->all());
    }

    private function decimal(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(2);
    }

    /**
     * @param  array<int, mixed>  $taxIds
     * @return list<int>
     */
    private function sorted(array $taxIds): array
    {
        $ids = array_map(static fn (mixed $id): int => (int) $id, array_values($taxIds));
        sort($ids);

        return $ids;
    }
}
