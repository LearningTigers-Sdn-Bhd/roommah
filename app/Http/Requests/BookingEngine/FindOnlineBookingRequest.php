<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Swaps a booking's short code and email for its token. Every miss answers the same 404.
 */
final class FindOnlineBookingRequest extends FormRequest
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
        return [
            'short_code' => ['required', 'string', 'max:12'],
            'email' => ['required', 'email', 'max:254'],
        ];
    }
}
