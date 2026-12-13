<?php

declare(strict_types=1);

namespace App\Http\Requests\Housekeeping;

use App\Enums\Rooms\HousekeepingStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateHousekeepingStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::enum(HousekeepingStatus::class)],
        ];
    }

    public function status(): HousekeepingStatus
    {
        return HousekeepingStatus::from((string) $this->validated('status'));
    }
}
