<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Enums\Rooms\RoomBlockReason;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * The search and filters for the past blocks on the room blocks page.
 */
final class RoomBlockHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'search' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', Rule::enum(RoomBlockReason::class)],
            'group' => ['bail', 'nullable', 'integer', Rule::exists('room_groups', 'id')->where('property_id', $property->id)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array{search: string, reason: string, group: string} */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search')),
            'reason' => (string) $this->validated('reason'),
            'group' => (string) $this->validated('group'),
        ];
    }
}
