<?php

declare(strict_types=1);

namespace App\Data\Folio;

use App\Models\Folio\FolioLine;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class DiscountQuoteLineData extends Data
{
    public function __construct(
        public int $folioLineId,
        public string $date,
        public string $description,
        public string $amount,
        public ?string $share,
    ) {}

    public static function fromLine(FolioLine $line, ?string $share): self
    {
        return new self(
            folioLineId: $line->id,
            date: $line->service_date->toDateString(),
            description: $line->description,
            amount: (string) $line->amount,
            share: $share,
        );
    }
}
