<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Enums\Staff\PermissionEnum;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class ChangeGroupDatesRequest extends FormRequest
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
            'unit_ids' => ['required', 'array', 'min:1', 'max:200'],
            'unit_ids.*' => ['integer', 'min:1'],
            'arrival_date' => ['nullable', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d'],
            'restriction_override_reason' => ['nullable', 'string', 'max:500'],
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return list<int>
     */
    public function unitIds(): array
    {
        return array_values(array_unique(array_map(intval(...), (array) $this->validated('unit_ids'))));
    }

    public function arrival(): ?CarbonImmutable
    {
        $val = $this->validated('arrival_date');

        return is_string($val) && $val !== '' ? CarbonImmutable::parse($val)->startOfDay() : null;
    }

    public function departure(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('departure_date'))->startOfDay();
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
}
