<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssignRoomOwnerRequest extends FormRequest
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

        return [
            'room_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('rooms', 'id')->where('property_id', $property instanceof Property ? $property->id : 0)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'owner_share_percent' => ['required', 'decimal:0,2', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function startsOn(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->validated('starts_on'));
    }

    public function endsOn(): ?CarbonImmutable
    {
        $date = $this->validated('ends_on');

        return is_string($date) ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null;
    }
}
