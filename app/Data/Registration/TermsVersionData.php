<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Models\Registration\RegistrationCardTerms;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TermsVersionData extends Data
{
    public function __construct(
        public int $version,
        public string $body,
        public string $publishedAt,
        public ?string $publishedBy,
        public bool $isTemplate,
    ) {}

    public static function fromModel(RegistrationCardTerms $terms): self
    {
        return new self(
            version: $terms->version,
            body: $terms->body,
            publishedAt: $terms->published_at->toIso8601String(),
            publishedBy: $terms->publisher?->name,
            isTemplate: $terms->preset !== null,
        );
    }
}
