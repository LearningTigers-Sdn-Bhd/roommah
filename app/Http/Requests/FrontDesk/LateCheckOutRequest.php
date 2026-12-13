<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Enums\Staff\PermissionEnum;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class LateCheckOutRequest extends FormRequest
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
            'new_time' => ['required', 'date_format:H:i'],
            'do_not_charge' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
            'expected_fee' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }

    public function newTime(): string
    {
        return (string) $this->validated('new_time');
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
}
