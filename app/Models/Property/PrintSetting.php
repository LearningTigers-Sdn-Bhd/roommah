<?php

declare(strict_types=1);

namespace App\Models\Property;

use App\Enums\Property\PdfFont;
use App\Enums\Property\PdfFontSize;
use App\Enums\Property\PdfTableStyle;
use App\Models\Catalogues\Tax;
use Carbon\CarbonImmutable;
use Database\Factories\Property\PrintSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Property-level PDF presentation and document switches.
 *
 * @property int $id
 * @property int $property_id
 * @property PdfFont $font
 * @property PdfFontSize $font_size
 * @property PdfTableStyle $table_style
 * @property bool $show_logo
 * @property bool $show_address
 * @property bool $show_contact
 * @property bool $show_registration_number
 * @property bool $show_tin
 * @property string|null $footer_text
 * @property bool $show_unit_on_lines
 * @property bool $nightly_breakdown
 * @property bool $tax_breakdown
 * @property bool $show_amount_in_words
 * @property bool $show_signature_lines
 * @property string|null $bank_details
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'font',
    'font_size',
    'table_style',
    'show_logo',
    'show_address',
    'show_contact',
    'show_registration_number',
    'show_tin',
    'footer_text',
    'show_unit_on_lines',
    'nightly_breakdown',
    'tax_breakdown',
    'show_amount_in_words',
    'show_signature_lines',
    'bank_details',
])]
final class PrintSetting extends Model
{
    /** @use HasFactory<PrintSettingFactory> */
    use HasFactory;

    /**
     * Read the property's print settings or return an unsaved default instance without writing on read.
     */
    public static function forProperty(Property $property): self
    {
        $existing = self::query()
            ->where('property_id', $property->id)
            ->with('taxes')
            ->first();

        if ($existing instanceof self) {
            return $existing;
        }

        $defaults = new self([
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
        ]);
        $defaults->property_id = $property->id;
        $defaults->setRelation('taxes', collect());

        return $defaults;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'font' => PdfFont::class,
            'font_size' => PdfFontSize::class,
            'table_style' => PdfTableStyle::class,
            'show_logo' => 'boolean',
            'show_address' => 'boolean',
            'show_contact' => 'boolean',
            'show_registration_number' => 'boolean',
            'show_tin' => 'boolean',
            'show_unit_on_lines' => 'boolean',
            'nightly_breakdown' => 'boolean',
            'tax_breakdown' => 'boolean',
            'show_amount_in_words' => 'boolean',
            'show_signature_lines' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsToMany<Tax, $this> */
    public function taxes(): BelongsToMany
    {
        return $this->belongsToMany(Tax::class, 'print_setting_taxes');
    }
}
