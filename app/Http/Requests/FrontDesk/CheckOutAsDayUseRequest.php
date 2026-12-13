<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Data\FrontDesk\CheckOutCollectData;
use App\Data\FrontDesk\CheckOutDamageData;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CheckOutAsDayUseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'start' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'end' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'rate_plan_id' => ['nullable', 'integer', Rule::exists('rate_plans', 'id')->where('property_id', $property->id)],
            'no_plan' => ['boolean'],
            'amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'reason' => ['nullable', 'string', 'max:500'],
            'refund_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'collect_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'payment_method_id' => [
                'nullable',
                'required_with:collect_amount',
                'integer',
                Rule::exists('payment_methods', 'id')->where('property_id', $property->id),
            ],
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'uuid'],
            'damage_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'damage_note' => ['nullable', 'string', 'max:250'],
        ];
    }

    public function start(): ?string
    {
        $val = $this->validated('start');

        return is_string($val) && $val !== '' ? $val : null;
    }

    public function end(): ?string
    {
        $val = $this->validated('end');

        return is_string($val) && $val !== '' ? $val : null;
    }

    public function ratePlanId(): ?int
    {
        $val = $this->validated('rate_plan_id');

        return is_numeric($val) ? (int) $val : null;
    }

    public function noPlan(): bool
    {
        return (bool) $this->validated('no_plan', false);
    }

    public function amount(): ?string
    {
        $val = $this->validated('amount');

        return is_string($val) && $val !== '' ? $val : null;
    }

    public function reason(): ?string
    {
        $val = $this->validated('reason');

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function refundAmount(): ?string
    {
        /** @var User $user */
        $user = $this->user();
        $val = $this->validated('refund_amount');

        return is_string($val) && $val !== '' && $user->can(PermissionEnum::PaymentRefund->value) ? $val : null;
    }

    public function collectBalance(): ?CheckOutCollectData
    {
        /** @var User $user */
        $user = $this->user();
        $amount = $this->validated('collect_amount');

        if (! is_string($amount) || $amount === '' || ! $user->can(PermissionEnum::PaymentRecord->value)) {
            return null;
        }

        $validated = $this->validated();

        return new CheckOutCollectData(
            paymentMethodId: (int) $validated['payment_method_id'],
            amount: $amount,
            reference: isset($validated['reference']) && is_string($validated['reference']) && trim($validated['reference']) !== ''
                ? trim($validated['reference'])
                : null,
            idempotencyKey: (string) ($validated['idempotency_key'] ?? ''),
        );
    }

    public function damage(): ?CheckOutDamageData
    {
        /** @var User $user */
        $user = $this->user();
        $amount = $this->validated('damage_amount');

        if (! is_string($amount) || $amount === '' || ! $user->can(PermissionEnum::FolioPostCharge->value)) {
            return null;
        }

        $note = $this->validated('damage_note');

        return new CheckOutDamageData(
            amount: $amount,
            note: is_string($note) && trim($note) !== '' ? trim($note) : null,
        );
    }

    public function idempotencyKey(): ?string
    {
        $val = $this->validated('idempotency_key');

        return is_string($val) && $val !== '' ? $val : null;
    }
}
