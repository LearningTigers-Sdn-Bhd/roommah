<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Enums\Guests\GuestBulkAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BulkUpdateGuestsRequest extends FormRequest
{
    public const int MAX_GUESTS = 100;

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $action = $this->action();

        return [
            'guest_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_GUESTS],
            'guest_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'reason' => [Rule::requiredIf($action === GuestBulkAction::Blacklist), 'nullable', 'string', 'max:500'],
            'confirmation' => [Rule::requiredIf($action === GuestBulkAction::Anonymize), 'nullable', 'string', Rule::in(['Confirm'])],
        ];
    }

    public function action(): GuestBulkAction
    {
        return GuestBulkAction::from((string) $this->route('action'));
    }

    /** @return list<int> */
    public function guestIds(): array
    {
        return array_values(array_map(intval(...), (array) $this->validated('guest_ids')));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'guest_ids.max' => __('Select up to :max guests at a time.'),
            'confirmation.required' => __('Type Confirm to continue.'),
            'confirmation.in' => __('Type Confirm to continue.'),
        ];
    }
}
