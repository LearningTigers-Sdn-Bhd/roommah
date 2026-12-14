<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The rate plan a booking on an OTA rate that is not mapped at Channex is saved on. Null clears it.
 */
final class SetChannelUnmappedRatePlanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Property|null $property */
        $property = $this->route('property');

        return [
            'rate_plan_id' => [
                'nullable',
                'integer',
                Rule::exists('rate_plans', 'id')->where('property_id', $property?->id),
            ],
        ];
    }

    public function ratePlanId(): ?int
    {
        $value = $this->validated('rate_plan_id');

        return $value === null ? null : (int) $value;
    }
}
