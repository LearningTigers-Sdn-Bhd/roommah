<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use Illuminate\Foundation\Http\FormRequest;

final class UnitUndoRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
