<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use App\Enums\Facilities\FacilitySessionLength;
use Illuminate\Validation\Rule;

final class AddFacilitySessionsRequest extends FacilitySessionRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'length' => ['nullable', 'string', Rule::enum(FacilitySessionLength::class)]];
    }

    public function length(): FacilitySessionLength
    {
        return FacilitySessionLength::from((string) $this->validated('length', FacilitySessionLength::Whole->value) ?: FacilitySessionLength::Whole->value);
    }
}
