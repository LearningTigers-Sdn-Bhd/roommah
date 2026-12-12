<?php

declare(strict_types=1);

namespace Database\Factories\Property;

use App\Enums\Property\PdfFont;
use App\Enums\Property\PdfFontSize;
use App\Enums\Property\PdfTableStyle;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PrintSetting>
 */
final class PrintSettingFactory extends Factory
{
    protected $model = PrintSetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'font' => PdfFont::Office,
            'font_size' => PdfFontSize::Medium,
            'table_style' => PdfTableStyle::Lined,
            'show_logo' => true,
            'show_address' => true,
            'show_contact' => true,
            'show_registration_number' => true,
            'show_tin' => false,
            'footer_text' => null,
            'show_unit_on_lines' => false,
            'nightly_breakdown' => true,
            'tax_breakdown' => true,
            'show_amount_in_words' => false,
            'show_signature_lines' => false,
            'bank_details' => null,
        ];
    }
}
