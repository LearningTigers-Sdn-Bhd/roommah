<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Illuminate\Foundation\Http\FormRequest;

/**
 * An API only client names the approved page the guest returns to. A microsite has its own page.
 */
final class HoldPaymentRequest extends FormRequest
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
        return ['return_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https']];
    }

    public function returnUrl(): ?string
    {
        $value = $this->validated('return_url');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
