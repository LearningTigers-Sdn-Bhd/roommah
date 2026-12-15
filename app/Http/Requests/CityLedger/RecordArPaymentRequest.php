<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use App\Data\CityLedger\NewArPaymentData;
use App\Enums\Staff\PermissionEnum;
use App\Support\Input;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class RecordArPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->boolean('allocate') || $this->user()?->can(PermissionEnum::CityLedgerAllocate->value) === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => Input::text($this->input('amount')),
            'reference' => Input::optionalText($this->input('reference')),
            'notes' => Input::optionalText($this->input('notes')),
            'idempotency_key' => Input::text($this->input('idempotency_key')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_method_id' => ['required', 'integer', 'min:1', 'max:9223372036854775807'],
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'received_on' => ['nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocate' => ['nullable', 'boolean'],
            'idempotency_key' => ['required', 'string', 'uuid'],
        ];
    }

    public function paymentData(): NewArPaymentData
    {
        $validated = $this->validated();
        $receivedOn = $validated['received_on'] ?? null;

        return new NewArPaymentData(
            paymentMethodId: (int) $validated['payment_method_id'],
            amount: (string) $validated['amount'],
            receivedOn: is_string($receivedOn) ? CarbonImmutable::parse($receivedOn) : null,
            reference: isset($validated['reference']) ? (string) $validated['reference'] : null,
            notes: isset($validated['notes']) ? (string) $validated['notes'] : null,
            idempotencyKey: (string) Str::lower((string) $validated['idempotency_key']),
        );
    }

    public function allocate(): bool
    {
        return (bool) ($this->validated('allocate') ?? false);
    }
}
