<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Property\Property;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use LogicException;

final class BankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $swift = Str::of(CatalogueRules::text($this->input('swift_code')))->upper()->toString();

        $this->merge([
            'bank_name' => CatalogueRules::text($this->input('bank_name')),
            'account_name' => CatalogueRules::text($this->input('account_name')),
            'account_number' => CatalogueRules::text($this->input('account_number')),
            'swift_code' => $swift === '' ? null : $swift,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $account = $this->route('bankAccount');
        if (! $account instanceof PropertyBankAccount) {
            $account = null;
        }

        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'account_name' => ['required', 'string', 'max:150'],
            'account_number' => [
                'required', 'string', 'max:34',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $account): void {
                    $normalized = $this->normalizeNumber((string) $value);
                    $taken = PropertyBankAccount::query()
                        ->where('property_id', $property->id)
                        ->whereRaw("upper(regexp_replace(account_number, '[ -]', '', 'g')) = ?", [$normalized])
                        ->when($account instanceof PropertyBankAccount, fn ($query) => $query->whereKeyNot($account->id))
                        ->exists();
                    if ($taken) {
                        $fail(__('Another account already uses this number.'));
                    }
                },
            ],
            'swift_code' => ['nullable', 'string', 'regex:/^([A-Z0-9]{8}|[A-Z0-9]{11})$/'],
            'active' => ['required', 'boolean'],
        ];
    }

    private function normalizeNumber(string $accountNumber): string
    {
        return Str::of($accountNumber)->replaceMatches('/[ -]+/', '')->upper()->toString();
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
