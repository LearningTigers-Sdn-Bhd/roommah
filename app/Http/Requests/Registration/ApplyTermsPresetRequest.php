<?php

declare(strict_types=1);

namespace App\Http\Requests\Registration;

use App\Enums\Property\Locale;
use App\Enums\Registration\TermsPreset;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ApplyTermsPresetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', Rule::enum(Locale::class)],
            'preset' => ['sometimes', 'nullable', 'string', Rule::enum(TermsPreset::class)],
        ];
    }

    public function locale(): Locale
    {
        return Locale::from((string) $this->validated('locale'));
    }

    public function preset(): ?TermsPreset
    {
        $preset = $this->validated('preset');

        return is_string($preset) ? TermsPreset::from($preset) : null;
    }
}
