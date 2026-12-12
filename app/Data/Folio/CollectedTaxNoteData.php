<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CollectedTaxNoteData extends Data
{
    /**
     * @param  list<string>  $taxes
     * @param  list<int>  $moveLineIds
     */
    public function __construct(
        public string $payer,
        public array $taxes,
        public ?int $companyId = null,
        public array $moveLineIds = [],
        public ?int $moveToFolioId = null,
        public ?string $moveTo = null,
    ) {}
}
