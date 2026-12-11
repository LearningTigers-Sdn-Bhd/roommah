<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Enums\Catalogues\DiscountScope;
use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class DiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $codeIds = $this->input('transaction_code_ids', []);

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'code' => CatalogueRules::normalizeCode($this->input('code')),
            'value' => filled($this->input('value')) ? $this->input('value') : null,
            'transaction_code_ids' => is_array($codeIds)
                ? array_values(array_map(static fn (mixed $id): int => (int) $id, $codeIds))
                : $codeIds,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $current = $this->route('discount');
        if (! $current instanceof Discount) {
            $current = null;
        }

        return [
            'name' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    $taken = Discount::query()
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($current instanceof Discount, fn (Builder $query) => $query->whereKeyNot($current->id))
                        ->exists();
                    if ($taken) {
                        $fail(__('Another discount already uses this name.'));
                    }
                },
            ],
            'code' => CatalogueRules::code($property, $current?->transaction_code_id),
            'type' => ['required', Rule::enum(DiscountType::class)],
            'value' => match ($this->input('type')) {
                DiscountType::Percent->value => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:100'],
                DiscountType::Fixed->value => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', $this->moneyRule($property)],
                default => ['nullable'],
            },
            'allow_override' => ['required', 'boolean'],
            'scope' => ['required', Rule::enum(DiscountScope::class)],
            'active' => ['required', 'boolean'],
            'transaction_code_ids' => [
                'present', 'array', 'distinct',
                Rule::requiredIf($this->input('scope') === DiscountScope::Selected->value),
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    if (! is_array($value) || $this->input('scope') !== DiscountScope::Selected->value) {
                        return;
                    }
                    $valid = TransactionCode::query()
                        ->where('property_id', $property->id)
                        ->where('kind', TransactionKind::Charge)
                        ->whereKey($value)
                        ->count();
                    if ($valid !== count($value)) {
                        $fail(__('Choose charges from this property.'));
                    }
                },
            ],
            'transaction_code_ids.*' => ['integer'],
        ];
    }

    private function moneyRule(Property $property): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($property): void {
            $decimals = CatalogueRules::currencyDecimals($property);
            $pattern = $decimals === 0 ? '/^\d+$/' : '/^\d+(?:\.\d{1,'.$decimals.'})?$/';
            if (preg_match($pattern, (string) $value) !== 1) {
                $fail($decimals === 0
                    ? __('Use a whole amount. This property currency has no decimals.')
                    : __('Use at most :count decimals.', ['count' => $decimals]));
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'transaction_code_ids.required' => __('Choose at least one charge.'),
        ];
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
