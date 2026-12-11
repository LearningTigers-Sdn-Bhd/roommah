<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\PolicyTab;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use LogicException;

final class RoomRevenuePolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'text_en' => trim((string) $this->input('text_en', '')),
            'text_ms' => trim((string) $this->input('text_ms', '')),
        ];

        $allowed = PolicyScope::allowedFor($this->code());

        if (count($allowed) === 1) {
            $merge['applies_to'] = $allowed[0]->value;
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();
        $isCancellation = $this->code() === SystemTransactionCode::CancellationRevenue;
        $fixed = 'exclude_unless:charge_mode,'.PolicyChargeMode::FixedAmount->value;
        $percentage = 'exclude_unless:charge_mode,'.PolicyChargeMode::Percentage->value;

        return [
            'charge_mode' => ['required', Rule::enum(PolicyChargeMode::class)],
            'amount' => $isCancellation
                ? ['exclude']
                : [$fixed, 'required', ...CatalogueRules::money($property), $this->decimalRange('0.01', '99999999.99')],
            'percent' => $isCancellation
                ? ['exclude']
                : [$percentage, 'required', ...CatalogueRules::percent(), $this->decimalRange('0.01', '100')],
            'percent_basis' => [$percentage, 'required', Rule::enum(PolicyRateBasis::class)],
            'applies_to' => ['required', Rule::enum(PolicyScope::class)->only(PolicyScope::allowedFor($this->code()))],
            'steps' => $isCancellation
                ? ['exclude_if:charge_mode,'.PolicyChargeMode::Free->value, 'required', 'array', 'min:1', 'max:20']
                : ['exclude'],
            'steps.*.days_before' => ['required', 'integer', 'min:0', 'max:365', 'distinct'],
            'steps.*.amount' => [$fixed, 'required', ...CatalogueRules::money($property), $this->decimalRange('0', '99999999.99')],
            'steps.*.percent' => [$percentage, 'required', ...CatalogueRules::percent(), $this->decimalRange('0', '100')],
            'own_taxes' => ['required', 'boolean'],
            'tax_ids' => ['exclude_unless:own_taxes,true', 'present', 'array'],
            'tax_ids.*' => ['integer', 'distinct', Rule::exists('taxes', 'id')->where('property_id', $property->id)],
            'text_en' => ['required', 'string', 'max:500'],
            'text_ms' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'steps.required' => __('Add at least one step.'),
            'steps.*.days_before.distinct' => __('Each step needs its own number of days.'),
            'steps.*.days_before.required' => __('Enter the days.'),
            'steps.*.amount.required' => __('Enter the amount.'),
            'steps.*.percent.required' => __('Enter the percent.'),
        ];
    }

    /**
     * The policy as typed, not saved, with its typed steps.
     */
    public function unsavedPolicy(): RoomRevenuePolicy
    {
        $validated = $this->validated();
        $policy = new RoomRevenuePolicy([
            ...Arr::except($validated, ['tax_ids', 'steps']),
            'code' => $this->code(),
        ]);
        $policy->setRelation(
            'steps',
            collect($this->steps())
                ->map(static fn (array $step): RoomRevenuePolicyStep => new RoomRevenuePolicyStep($step))
                ->sortByDesc('days_before')
                ->values(),
        );

        return $policy;
    }

    /**
     * @return list<array{days_before: int, amount: string|null, percent: string|null}>
     */
    public function steps(): array
    {
        /** @var array<int, array<string, mixed>> $raw */
        $raw = $this->validated('steps', []);

        return array_values(array_map(static fn (array $step): array => [
            'days_before' => (int) $step['days_before'],
            'amount' => isset($step['amount']) ? (string) $step['amount'] : null,
            'percent' => isset($step['percent']) ? (string) $step['percent'] : null,
        ], $raw));
    }

    /**
     * @return list<int>|null
     */
    public function ownTaxIds(): ?array
    {
        if (! $this->boolean('own_taxes')) {
            return null;
        }

        /** @var array<int, mixed> $ids */
        $ids = $this->validated('tax_ids', []);

        return array_map(static fn (mixed $id): int => (int) $id, array_values($ids));
    }

    public function code(): SystemTransactionCode
    {
        $tab = $this->route('tab');

        if (! $tab instanceof PolicyTab) {
            throw new LogicException('The policy tab route binding is missing.');
        }

        return $tab->code();
    }

    private function decimalRange(string $min, string $max): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($min, $max): void {
            if ($value === null || $value === '') {
                return;
            }

            try {
                $decimal = BigDecimal::of((string) $value);
            } catch (MathException) {
                return;
            }

            if ($decimal->isLessThan(BigDecimal::of($min))) {
                $fail(__('Enter at least :min.', ['min' => $min]));
            } elseif ($decimal->isGreaterThan(BigDecimal::of($max))) {
                $fail(__('Enter at most :max.', ['max' => $max]));
            }
        };
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}
