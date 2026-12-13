<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Enums\Staff\PermissionEnum;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UnitPolicyActionRequest extends FormRequest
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
        return [
            'unit_ids' => ['nullable', 'array', 'max:200'],
            'unit_ids.*' => ['integer', 'min:1'],
            'do_not_charge' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
            'expected_fee' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'expected_fees' => ['nullable', 'array'],
            'expected_fees.*' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'remove_add_ons' => ['boolean'],
            'refund_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'idempotency_key' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return list<int>
     */
    public function unitIds(): array
    {
        return array_values(array_unique(array_map(intval(...), (array) ($this->validated('unit_ids') ?? []))));
    }

    public function doNotCharge(): bool
    {
        /** @var User $user */
        $user = $this->user();

        return (bool) $this->validated('do_not_charge', false)
            && $user->can(PermissionEnum::FrontDeskWaiveFees->value);
    }

    public function reason(): ?string
    {
        $val = $this->validated('reason');

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function expectedFee(): ?string
    {
        $val = $this->validated('expected_fee');

        return is_string($val) && $val !== '' ? $val : null;
    }

    /**
     * @return array<int, string|null>
     */
    public function expectedFees(): array
    {
        $raw = $this->validated('expected_fees');

        if (! is_array($raw)) {
            return [];
        }

        $out = [];

        foreach ($raw as $unitId => $fee) {
            if (is_numeric($unitId)) {
                $out[(int) $unitId] = is_string($fee) && $fee !== '' ? $fee : null;
            }
        }

        return $out;
    }

    public function removeAddOns(): bool
    {
        return (bool) $this->validated('remove_add_ons', false);
    }

    public function refundAmount(): ?string
    {
        /** @var User $user */
        $user = $this->user();
        $val = $this->validated('refund_amount');

        return is_string($val) && $val !== '' && $user->can(PermissionEnum::PaymentRefund->value) ? $val : null;
    }

    public function idempotencyKey(): ?string
    {
        $val = $this->validated('idempotency_key');

        return is_string($val) && $val !== '' ? $val : null;
    }
}
