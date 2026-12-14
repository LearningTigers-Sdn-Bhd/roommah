<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use Illuminate\Foundation\Http\FormRequest;

final class IssueOwnerStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `revision` is the latest revision the page showed, 0 when nothing was issued. A stale page is refused.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'min:0', 'max:32767']];
    }

    public function revision(): int
    {
        return (int) $this->validated('revision');
    }
}
