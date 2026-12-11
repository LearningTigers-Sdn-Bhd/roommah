<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Models\Property\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class RoomRevenueTaxesRequest extends FormRequest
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
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'tax_ids' => ['present', 'array'],
            'tax_ids.*' => ['integer', 'distinct', Rule::exists('taxes', 'id')->where('property_id', $property->id)],
        ];
    }

    /**
     * @return list<int>
     */
    public function taxIds(): array
    {
        /** @var array<int, mixed> $ids */
        $ids = $this->validated('tax_ids', []);

        return array_map(static fn (mixed $id): int => (int) $id, array_values($ids));
    }
}
