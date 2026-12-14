<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Enums\Staff\PermissionEnum;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class ChangeUnitDatesRequest extends FormRequest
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
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d'],
            'do_not_charge' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
            'expected_fee' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'restriction_override_reason' => ['nullable', 'string', 'max:500'],
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
            'expected_fingerprint' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function arrival(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('arrival_date'))->startOfDay();
    }

    public function departure(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('departure_date'))->startOfDay();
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

    public function restrictionOverrideReason(): ?string
    {
        /** @var User $user */
        $user = $this->user();
        $val = $this->validated('restriction_override_reason');

        return is_string($val) && trim($val) !== '' && $user->can(PermissionEnum::RatesOverrideRestrictions->value)
            ? trim($val)
            : null;
    }

    public function expectedFingerprint(): ?string
    {
        $val = $this->validated('expected_fingerprint');

        return is_string($val) && $val !== '' ? $val : null;
    }
}
