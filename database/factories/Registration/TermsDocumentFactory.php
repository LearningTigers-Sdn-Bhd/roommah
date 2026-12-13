<?php

declare(strict_types=1);

namespace Database\Factories\Registration;

use App\Enums\Registration\TermsDocumentKind;
use App\Models\Property\Property;
use App\Models\Registration\TermsDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TermsDocument>
 */
final class TermsDocumentFactory extends Factory
{
    protected $model = TermsDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'kind' => TermsDocumentKind::RegistrationTerms,
            'name' => 'Standard',
            'is_default' => false,
        ];
    }

    public function asDefault(): self
    {
        return $this->state(fn (): array => ['is_default' => true]);
    }
}
