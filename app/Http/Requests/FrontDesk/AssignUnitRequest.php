<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssignUnitRequest extends FormRequest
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
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'room_id' => [
                'nullable',
                'required_without:bed_id',
                'prohibits:bed_id',
                'integer',
                Rule::exists('rooms', 'id')->where('property_id', $property->id),
            ],
            'bed_id' => [
                'nullable',
                'required_without:room_id',
                'prohibits:room_id',
                'integer',
                'min:1',
            ],
        ];
    }

    public function roomId(): ?int
    {
        $id = $this->validated('room_id');

        return is_numeric($id) ? (int) $id : null;
    }

    public function bedId(): ?int
    {
        $id = $this->validated('bed_id');

        return is_numeric($id) ? (int) $id : null;
    }
}
