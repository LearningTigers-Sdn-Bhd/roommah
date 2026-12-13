<?php

declare(strict_types=1);

namespace App\Http\Requests\GuestRequests;

use App\Enums\GuestRequests\GuestRequestSource;
use App\Enums\GuestRequests\GuestRequestType;
use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreGuestRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'details' => Input::text($this->input('details')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(GuestRequestType::class)],
            'source' => [
                'required',
                'string',
                Rule::in([
                    GuestRequestSource::InPerson->value,
                    GuestRequestSource::Phone->value,
                    GuestRequestSource::Message->value,
                ]),
            ],
            'details' => ['required', 'string', 'max:1000'],
            'reservation_unit_id' => ['nullable', 'integer', 'min:1'],
            'room_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function requestType(): GuestRequestType
    {
        return GuestRequestType::from((string) $this->validated('type'));
    }

    public function requestSource(): GuestRequestSource
    {
        return GuestRequestSource::from((string) $this->validated('source'));
    }
}
