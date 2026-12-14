<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use Illuminate\Foundation\Http\FormRequest;

final class OwnershipShareRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['owner_share_percent' => ['required', 'decimal:0,2', 'numeric', 'min:0', 'max:100']];
    }
}
