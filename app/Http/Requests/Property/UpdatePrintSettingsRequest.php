<?php

declare(strict_types=1);

namespace App\Http\Requests\Property;

use App\Enums\Property\PdfFont;
use App\Enums\Property\PdfFontSize;
use App\Enums\Property\PdfTableStyle;
use App\Models\Property\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePrintSettingsRequest extends FormRequest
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
        /** @var Property|null $property */
        $property = $this->route('property');
        $propertyId = $property instanceof Property ? $property->id : 0;

        return [
            'font' => ['required', Rule::enum(PdfFont::class)],
            'font_size' => ['required', Rule::enum(PdfFontSize::class)],
            'table_style' => ['required', Rule::enum(PdfTableStyle::class)],
            'show_logo' => ['sometimes', 'boolean'],
            'show_address' => ['sometimes', 'boolean'],
            'show_contact' => ['sometimes', 'boolean'],
            'show_registration_number' => ['sometimes', 'boolean'],
            'show_tin' => ['sometimes', 'boolean'],
            'footer_text' => ['nullable', 'string', 'max:500'],
            'show_unit_on_lines' => ['sometimes', 'boolean'],
            'nightly_breakdown' => ['sometimes', 'boolean'],
            'tax_breakdown' => ['sometimes', 'boolean'],
            'show_amount_in_words' => ['sometimes', 'boolean'],
            'show_signature_lines' => ['sometimes', 'boolean'],
            'bank_details' => ['nullable', 'string', 'max:500'],
            'tax_ids' => ['sometimes', 'array'],
            'tax_ids.*' => [
                'integer',
                Rule::exists('taxes', 'id')->where('property_id', $propertyId),
            ],
        ];
    }
}
