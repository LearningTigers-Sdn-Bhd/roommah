<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Enums\Reports\SpreadsheetFormat;
use App\Models\Property\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ExportHousekeepingRequest extends FormRequest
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
            'format' => ['sometimes', Rule::enum(SpreadsheetFormat::class)],
            'room_ids' => ['sometimes', 'array', 'max:500'],
            'room_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function spreadsheetFormat(): SpreadsheetFormat
    {
        return SpreadsheetFormat::from((string) $this->validated('format', SpreadsheetFormat::Xlsx->value));
    }

    /**
     * @return list<int>
     */
    public function roomIds(): array
    {
        $ids = array_values(array_map(intval(...), $this->validated('room_ids', [])));
        if ($ids === []) {
            return [];
        }

        $property = $this->route('property');
        abort_unless($property instanceof Property && $property->rooms()->active()->whereIn('id', $ids)->count() === count($ids), 404);

        return $ids;
    }
}
