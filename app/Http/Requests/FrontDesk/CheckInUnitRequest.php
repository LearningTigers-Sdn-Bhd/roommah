<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Data\FrontDesk\CollectNowData;
use App\Enums\FrontDesk\EndedStayChoice;
use App\Enums\Staff\PermissionEnum;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Guests\CountryOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CheckInUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();

        if ($this->filled('credit_override_reason') && ! $user->can(PermissionEnum::CompanyCreditOverride->value)) {
            return false;
        }

        return $this->endedStayChoice() !== EndedStayChoice::ArrivingToday
            || $user->can(PermissionEnum::ReservationsManage->value);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(CountryOptions $countryOptions): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'ended_stay_choice' => ['nullable', 'string', Rule::enum(EndedStayChoice::class)],
            'arrived_at' => ['nullable', 'required_if:ended_stay_choice,'.EndedStayChoice::ArrivedLastNight->value, 'date_format:H:i'],
            'nationality_code' => ['nullable', 'string', Rule::in($countryOptions->codes())],
            'without_card' => ['boolean'],
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
            'collect_now' => ['boolean'],
            'collect_taxes' => ['boolean'],
            'collect_tax_ids' => ['nullable', 'array'],
            'collect_tax_ids.*' => ['integer', 'min:1'],
            'collect_charge_ids' => ['nullable', 'array'],
            'collect_charge_ids.*' => ['integer', 'min:1'],
            'collect_master_tax_ids' => ['nullable', 'array'],
            'collect_master_tax_ids.*' => ['integer', 'min:1'],
            'room_charges' => ['boolean'],
            'collect_deposit' => ['boolean'],
            'payment_method_id' => [
                'nullable',
                'required_if:collect_now,true',
                'integer',
                Rule::exists('payment_methods', 'id')->where('property_id', $property->id),
            ],
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'required_if:collect_now,true', 'uuid'],
            'expected_total' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }

    public function endedStayChoice(): ?EndedStayChoice
    {
        $raw = $this->input('ended_stay_choice');

        return is_string($raw) ? EndedStayChoice::tryFrom($raw) : null;
    }

    public function arrivedAt(): ?string
    {
        $val = $this->validated('arrived_at');

        return is_string($val) && $val !== '' ? $val : null;
    }

    public function nationality(): ?string
    {
        $val = $this->validated('nationality_code');

        return is_string($val) && $val !== '' ? $val : null;
    }

    public function withoutCard(): bool
    {
        /** @var User $user */
        $user = $this->user();

        return (bool) $this->validated('without_card', false)
            && $user->can(PermissionEnum::FrontDeskCheckInWithoutCard->value);
    }

    public function creditOverrideReason(): ?string
    {
        $val = $this->validated('credit_override_reason');

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }

    public function collectNow(): ?CollectNowData
    {
        /** @var User $user */
        $user = $this->user();

        if (! (bool) $this->validated('collect_now', false) || ! $user->can(PermissionEnum::PaymentRecord->value)) {
            return null;
        }

        $validated = $this->validated();

        return new CollectNowData(
            taxes: (bool) ($validated['collect_taxes'] ?? false),
            deposit: (bool) ($validated['collect_deposit'] ?? false),
            paymentMethodId: (int) $validated['payment_method_id'],
            reference: isset($validated['reference']) && is_string($validated['reference']) && trim($validated['reference']) !== ''
                ? trim($validated['reference'])
                : null,
            idempotencyKey: (string) $validated['idempotency_key'],
            roomCharges: (bool) ($validated['room_charges'] ?? false),
            taxIds: array_key_exists('collect_tax_ids', $validated) && is_array($validated['collect_tax_ids'])
                ? array_values(array_map(intval(...), $validated['collect_tax_ids']))
                : null,
            chargeCodeIds: array_values(array_map(intval(...), is_array($validated['collect_charge_ids'] ?? null) ? $validated['collect_charge_ids'] : [])),
            masterTaxIds: array_values(array_map(intval(...), is_array($validated['collect_master_tax_ids'] ?? null) ? $validated['collect_master_tax_ids'] : [])),
            expectedTotal: isset($validated['expected_total']) && is_string($validated['expected_total']) ? $validated['expected_total'] : null,
        );
    }
}
