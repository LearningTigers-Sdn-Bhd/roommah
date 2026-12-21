<?php

declare(strict_types=1);

namespace App\Http\Requests\Housekeeping;

use App\Enums\Housekeeping\HousekeepingBulkAction;
use App\Models\Property\Property;
use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BulkUpdateRoomsRequest extends FormRequest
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
            'action' => ['required', 'string', Rule::enum(HousekeepingBulkAction::class)],
            'room_ids' => ['required', 'array', 'min:1', 'max:500'],
            'room_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'remark' => ['required_if:action,'.HousekeepingBulkAction::AddRemark->value, 'nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('remark')) {
            $this->merge(['remark' => Input::optionalText($this->input('remark'))]);
        }
    }

    public function bulkAction(): HousekeepingBulkAction
    {
        return HousekeepingBulkAction::from((string) $this->validated('action'));
    }

    /**
     * @return list<int>
     */
    public function roomIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = array_values($this->validated('room_ids'));

        $ids = array_map(intval(...), $ids);

        $property = $this->route('property');
        abort_unless($property instanceof Property && $property->rooms()->active()->whereIn('id', $ids)->count() === count($ids), 404);

        return $ids;
    }
}
