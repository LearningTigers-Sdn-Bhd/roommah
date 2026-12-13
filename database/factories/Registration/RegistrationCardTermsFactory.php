<?php

declare(strict_types=1);

namespace Database\Factories\Registration;

use App\Enums\Property\Locale;
use App\Models\Registration\RegistrationCardTerms;
use App\Models\Registration\TermsDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegistrationCardTerms>
 */
final class RegistrationCardTermsFactory extends Factory
{
    protected $model = RegistrationCardTerms::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'terms_document_id' => TermsDocument::factory(),
            'locale' => Locale::English,
            'version' => 1,
            'body' => "# Registration terms\n\nWelcome to {{property_name}}.\n\n- [ ] I agree to the house rules.",
            'preset' => null,
            'preset_version' => null,
            'published_at' => now(),
            'published_by' => null,
        ];
    }
}
