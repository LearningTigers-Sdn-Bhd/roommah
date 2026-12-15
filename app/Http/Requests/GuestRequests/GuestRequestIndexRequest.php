<?php

declare(strict_types=1);

namespace App\Http\Requests\GuestRequests;

use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\GuestRequests\GuestRequestType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GuestRequestIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(['active', ...array_column(GuestRequestStatus::cases(), 'value')])],
            'type' => ['nullable', 'string', Rule::enum(GuestRequestType::class)],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'room_id' => ['nullable', 'integer', 'min:1'],
            'stay_reference' => ['nullable', 'string', 'max:20'],
        ];
    }
}
