<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use App\Enums\BookingEngine\NearbyPlaceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class NearbyPlaceIndexRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(NearbyPlaceStatus::class)],
        ];
    }
}
