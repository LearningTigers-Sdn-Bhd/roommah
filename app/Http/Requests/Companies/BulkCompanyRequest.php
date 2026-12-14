<?php

declare(strict_types=1);

namespace App\Http\Requests\Companies;

use App\Enums\Companies\CompanyMarket;
use App\Enums\Companies\CompanyType;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Support\Input;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Bulk add: up to 200 company rows in one all-or-nothing save. Duplicate names fail on their row.
 */
final class BulkCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rows = $this->input('rows');

        if (! is_array($rows)) {
            return;
        }

        $this->merge([
            'rows' => array_map(static fn (mixed $row): mixed => is_array($row) ? [
                ...$row,
                'name' => Input::text($row['name'] ?? null),
                'contact_email' => Input::optionalText($row['contact_email'] ?? null),
                'contact_phone' => Input::optionalText($row['contact_phone'] ?? null),
                'portal_email' => Input::optionalText($row['portal_email'] ?? null),
                'credit_limit' => Input::optionalText($row['credit_limit'] ?? null),
                ...array_map(Input::optionalText(...), array_intersect_key($row, CompanyBillingRequest::fieldRules())),
                ...(is_string($row['billing_country_code'] ?? null)
                    ? ['billing_country_code' => mb_strtoupper(trim($row['billing_country_code'])) ?: null]
                    : []),
            ] : $row, $rows),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $billing = [];

        foreach (CompanyBillingRequest::fieldRules() as $field => $rule) {
            $billing["rows.*.{$field}"] = $rule;
        }

        return $billing + [
            'rows.*.portal_cancel_cutoff_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'rows.*.portal_email' => ['nullable', 'string', 'email', 'max:255'],
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*' => ['required', 'array'],
            'rows.*.name' => ['required', 'string', 'max:150'],
            'rows.*.type' => ['required', Rule::enum(CompanyType::class)],
            'rows.*.market' => ['nullable', Rule::enum(CompanyMarket::class)],
            'rows.*.contact_email' => ['nullable', 'string', 'email', 'max:255'],
            'rows.*.contact_phone' => ['nullable', 'string', 'max:20'],
            'rows.*.credit_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'rows.*.payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'rows.*.direct_bill_enabled' => ['required', 'boolean'],
        ];
    }

    /**
     * Checks the whole file at once, so 200 rows cost one query, not 200.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $rows = $this->input('rows');

                if (! is_array($rows) || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $property = $this->property();
                $names = [];
                $duplicatesInFile = [];

                foreach ($rows as $index => $row) {
                    $name = mb_strtolower((string) ($row['name'] ?? ''));

                    if ($name === '') {
                        continue;
                    }

                    if (isset($names[$name])) {
                        $duplicatesInFile[$index] = true;

                        continue;
                    }

                    $names[$name] = true;
                }

                $existing = Company::query()
                    ->where('property_id', $property->id)
                    ->whereIn(DB::raw('lower(name)'), array_keys($names))
                    ->get(['name'])
                    ->map(static fn (Company $company): string => mb_strtolower($company->name))
                    ->flip();

                foreach ($rows as $index => $row) {
                    $name = mb_strtolower((string) ($row['name'] ?? ''));

                    if (isset($duplicatesInFile[$index])) {
                        $validator->errors()->add("rows.{$index}.name", __('This name appears twice in the file.'));
                    } elseif ($name !== '' && $existing->has($name)) {
                        $validator->errors()->add("rows.{$index}.name", __('A company with this name already exists at this property.'));
                    }
                }
            },
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values(array_map(static fn (array $row): array => [
            'name' => (string) $row['name'],
            'type' => $row['type'],
            'market' => $row['market'] ?? null,
            'contact_email' => $row['contact_email'] ?? null,
            'contact_phone' => $row['contact_phone'] ?? null,
            'direct_bill_enabled' => (bool) $row['direct_bill_enabled'],
            'credit_limit' => $row['credit_limit'] ?? null,
            'payment_terms_days' => $row['payment_terms_days'] ?? null,
            'portal_cancel_cutoff_days' => $row['portal_cancel_cutoff_days'] ?? null,
            'portal_email' => $row['portal_email'] ?? null,
            ...array_intersect_key($row, CompanyBillingRequest::fieldRules()),
        ], $this->validated()['rows']));

        return $rows;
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
