<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Enums\Catalogues\TaxRateType;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;

final class TaxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $registrationNumber = filled($this->input('registration_number'))
            ? Str::of((string) $this->input('registration_number'))->trim()->upper()->replaceMatches('/\s+/', ' ')->toString()
            : null;

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'code' => CatalogueRules::normalizeCode($this->input('code')),
            'registration_number' => $registrationNumber,
        ]);
    }

    /**
     * @return array{name: string, code: string, rate_type: string, rate: string, bed_rate: string|null, is_inclusive: bool, foreign_guests_only: bool, collect_at_check_in: bool, can_be_waived: bool, registration_number: string|null, enabled: bool}
     */
    public function toAttributes(): array
    {
        $attributes = $this->validated();

        return [
            'name' => (string) $attributes['name'],
            'code' => (string) $attributes['code'],
            'rate_type' => (string) $attributes['rate_type'],
            'rate' => (string) $attributes['rate'],
            'bed_rate' => $this->input('rate_type') === TaxRateType::Flat->value && filled($this->input('bed_rate'))
                ? (string) $this->input('bed_rate')
                : null,
            'is_inclusive' => (bool) $attributes['is_inclusive'],
            'foreign_guests_only' => (bool) $attributes['foreign_guests_only'],
            'collect_at_check_in' => (bool) $attributes['collect_at_check_in'],
            'can_be_waived' => (bool) $attributes['can_be_waived'],
            'registration_number' => filled($attributes['registration_number'] ?? null) ? (string) $attributes['registration_number'] : null,
            'enabled' => (bool) $attributes['enabled'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $current = $this->route('tax');
        $current = $current instanceof Tax ? $current : null;
        $percent = $this->input('rate_type') === TaxRateType::Percent->value;

        return [
            'name' => [
                'required', 'string', 'max:100',
                $this->uniqueTax($property, $current, 'name', __('Another tax already uses this name.')),
            ],
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[A-Z0-9]+(?:_[A-Z0-9]+)*$/',
                $this->uniqueTax($property, $current, 'code', __('Another tax already uses this code.')),
                $this->postingCodeIsFree($property, $current),
            ],
            'rate_type' => ['required', Rule::enum(TaxRateType::class)],
            'rate' => [
                'required', 'numeric', 'min:0.01',
                $percent ? 'max:100' : 'max:9999999999.99',
                ...($percent ? CatalogueRules::percent() : CatalogueRules::money($property)),
            ],
            'bed_rate' => ['nullable', ...CatalogueRules::money($property), 'min:0', 'max:9999999999.99'],
            'is_inclusive' => ['required', 'boolean'],
            'foreign_guests_only' => ['required', 'boolean'],
            'collect_at_check_in' => ['required', 'boolean'],
            'can_be_waived' => ['required', 'boolean'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'enabled' => ['required', 'boolean'],
        ];
    }

    private function uniqueTax(Property $property, ?Tax $current, string $column, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($property, $current, $column, $message): void {
            $expression = match ($column) {
                'name' => 'lower(name) = ?',
                'code' => 'lower(code) = ?',
                default => throw new LogicException('Unsupported unique tax column.'),
            };
            $taken = Tax::query()
                ->where('property_id', $property->id)
                ->whereRaw($expression, [mb_strtolower((string) $value)])
                ->when($current instanceof Tax, fn (Builder $query) => $query->whereKeyNot($current->id))
                ->exists();

            if ($taken) {
                $fail($message);
            }
        };
    }

    private function postingCodeIsFree(Property $property, ?Tax $current): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
            if ($current instanceof Tax && $current->transactionCode()->where('is_system', true)->exists()) {
                return;
            }

            $taken = TransactionCode::query()
                ->where('property_id', $property->id)
                ->whereRaw('lower(code) = ?', [mb_strtolower('TAX_'.(string) $value)])
                ->when($current instanceof Tax, fn (Builder $query) => $query->whereKeyNot($current->transaction_code_id))
                ->exists();

            if ($taken) {
                $fail(__('The posting code TAX_:code is already in use.', ['code' => $value]));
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
