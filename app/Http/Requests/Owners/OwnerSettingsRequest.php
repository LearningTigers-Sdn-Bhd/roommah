<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use App\Enums\Owners\OwnerRevenueBase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OwnerSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Every field is optional, so the page can save one setting at a time.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'show_amounts' => ['sometimes', 'boolean'],
            'revenue_base' => ['sometimes', Rule::enum(OwnerRevenueBase::class)],
            'default_share_percent' => ['sometimes', 'decimal:0,2', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
