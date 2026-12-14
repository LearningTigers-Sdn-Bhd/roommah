<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use App\Enums\Onboarding\GoLiveDecision;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GoLiveReviewData extends Data
{
    /** @param list<string> $flags */
    public function __construct(
        public string $submittedAt,
        public ?GoLiveDecision $decision,
        public ?string $note,
        public ?string $decidedAt,
        public ?string $openingDate,
        public array $flags,
    ) {}
}
