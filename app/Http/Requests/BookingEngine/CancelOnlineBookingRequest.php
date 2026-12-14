<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A guest cancelling online sends the refund they saw, so a changed amount is refused instead of applied silently.
 */
final class CancelOnlineBookingRequest extends FormRequest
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
        return ['expected_refund' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/']];
    }

    public function expectedRefund(): string
    {
        return (string) $this->validated('expected_refund');
    }
}
