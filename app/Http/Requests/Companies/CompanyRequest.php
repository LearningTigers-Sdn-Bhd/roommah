<?php

declare(strict_types=1);

namespace App\Http\Requests\Companies;

use App\Enums\Companies\CompanyMarket;
use App\Enums\Companies\CompanyType;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * The company form: identity, how the company pays, and its credit terms.
 */
final class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Input::text($this->input('name')),
            'contact_email' => Input::optionalText($this->input('contact_email')),
            'contact_phone' => Input::optionalText($this->input('contact_phone')),
            'portal_email' => Input::optionalText($this->input('portal_email')),
            'credit_limit' => Input::optionalText($this->input('credit_limit')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $company = $this->route()?->parameter('company');
        $companyId = $company instanceof Company ? $company->id : null;

        return [
            'name' => [
                'required', 'string', 'max:150',
                static function (string $attribute, mixed $value, Closure $fail) use ($property, $companyId): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $taken = Company::query()
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower(trim($value))])
                        ->when($companyId !== null, static fn ($query) => $query->whereKeyNot($companyId))
                        ->exists();

                    if ($taken) {
                        $fail(__('A company with this name already exists at this property.'));
                    }
                },
            ],
            'type' => ['required', Rule::enum(CompanyType::class)],
            'market' => ['nullable', Rule::enum(CompanyMarket::class)],
            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'direct_bill_enabled' => ['required', 'boolean'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'pays_collected_taxes' => ['required', 'boolean'],
            'payment_schedule_enabled' => ['required', 'boolean'],
            'agent_deposit_percent' => ['nullable', 'integer', 'min:1', 'max:100', 'required_with:agent_deposit_hours,agent_full_payment_days'],
            'agent_deposit_hours' => ['nullable', 'integer', 'min:1', 'max:8760', 'required_with:agent_deposit_percent,agent_full_payment_days'],
            'agent_full_payment_days' => ['nullable', 'integer', 'min:1', 'max:365', 'required_with:agent_deposit_percent,agent_deposit_hours'],
            'portal_cancel_cutoff_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            // Used on create only; an existing company's login has its own endpoint.
            'portal_email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('A company with this name already exists at this property.'),
        ];
    }

    /**
     * The fields the company form owns, in the shape the Action fills.
     *
     * @return array<string, mixed>
     */
    public function companyAttributes(): array
    {
        $validated = $this->validated();

        return [
            'name' => (string) $validated['name'],
            'type' => $validated['type'],
            'market' => $validated['market'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'direct_bill_enabled' => (bool) $validated['direct_bill_enabled'],
            'credit_limit' => $validated['credit_limit'] ?? null,
            'payment_terms_days' => $validated['payment_terms_days'] ?? null,
            'pays_collected_taxes' => (bool) $validated['pays_collected_taxes'],
            'payment_schedule_enabled' => (bool) $validated['payment_schedule_enabled'],
            'agent_deposit_percent' => $validated['agent_deposit_percent'] ?? null,
            'agent_deposit_hours' => $validated['agent_deposit_hours'] ?? null,
            'agent_full_payment_days' => $validated['agent_full_payment_days'] ?? null,
            'portal_cancel_cutoff_days' => $validated['portal_cancel_cutoff_days'] ?? null,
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
