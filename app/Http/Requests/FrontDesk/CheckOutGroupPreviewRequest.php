<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

/**
 * Validates read-only group check-out preview recalculation requests.
 */
final class CheckOutGroupPreviewRequest extends CheckOutGroupRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['rows'] = ['sometimes', 'array', 'max:200'];

        return $rules;
    }

    public function hasRows(): bool
    {
        return $this->has('rows');
    }
}
