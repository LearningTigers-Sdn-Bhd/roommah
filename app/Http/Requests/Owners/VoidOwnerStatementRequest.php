<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;

final class VoidOwnerStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['reason' => Input::text($this->input('reason'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1', 'max:32767'],
            'reason' => ['required', 'string', 'max:300'],
        ];
    }

    public function revision(): int
    {
        return (int) $this->validated('revision');
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}
