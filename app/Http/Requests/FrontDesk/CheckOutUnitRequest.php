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

final class CheckOutUnitRequest extends FormRequest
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
            'expected_fingerprint' => ['nullable', 'string', 'max:128'],
            'do_not_charge' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
            'expected_fee' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'left_yesterday' => ['boolean'],
            'damage_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'damage_note' => ['nullable', 'string', 'max:250'],
        ];
    }

    public function refundAmount(): ?string
    {
        /** @var User $user */
        $user = $this->user();
        $val = $this->validated('refund_amount');

        if (! is_string($val) || $val === '' || ! $user->can(PermissionEnum::PaymentRefund->value)) {
            return null;
        }

        return $val;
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

    public function leftYesterday(): bool
    {
        return (bool) $this->validated('left_yesterday', false);
    }

    public function idempotencyKey(): ?string
    {
        $val = $this->validated('idempotency_key');

        return is_string($val) && $val !== '' ? $val : null;
    }

    public function expectedFingerprint(): ?string
    {
        $val = $this->validated('expected_fingerprint');

        return is_string($val) && $val !== '' ? $val : null;
    }
}
