<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use App\Enums\Owners\OwnerPaymentMethod;
use App\Enums\Owners\OwnerPaymentStatus;
use App\Support\Input;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OwnerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reference' => Input::optionalText($this->input('reference')),
            'note' => Input::optionalText($this->input('note')),
        ]);
    }

    /**
     * Paid and partly paid need an amount and the date it left. On hold needs a reason. The date may not be in the
     * future, which the Action checks in the property's own time zone.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $paid = in_array($this->input('status'), [OwnerPaymentStatus::Paid->value, OwnerPaymentStatus::Partial->value], true);

        return [
            'status' => ['required', Rule::enum(OwnerPaymentStatus::class)->only(OwnerPaymentStatus::recordable())],
            'amount' => [$paid ? 'required' : 'nullable', 'string', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', 'not_regex:/\A0+(?:\.0+)?\z/'],
            'paid_on' => [$paid ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'method' => ['nullable', Rule::enum(OwnerPaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => [$this->input('status') === OwnerPaymentStatus::OnHold->value ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => __('Enter the amount.'),
            'amount.regex' => __('Enter an amount like 1250.00.'),
            'amount.not_regex' => __('Enter an amount greater than zero.'),
            'paid_on.required' => __('Pick the date the payment left.'),
            'note.required' => __('Say why the payment is on hold.'),
        ];
    }

    /**
     * @return array{status: OwnerPaymentStatus, amount: ?string, paid_on: ?CarbonImmutable, method: ?string, reference: ?string, note: ?string}
     */
    public function payment(): array
    {
        $data = $this->validated();

        return [
            'status' => OwnerPaymentStatus::from($data['status']),
            'amount' => $data['amount'] ?? null,
            'paid_on' => isset($data['paid_on']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['paid_on']) : null,
            'method' => $data['method'] ?? null,
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }
}
