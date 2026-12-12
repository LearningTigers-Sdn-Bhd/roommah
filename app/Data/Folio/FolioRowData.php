<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FolioRowData extends Data
{
    /**
     * @param  list<array{value: string, label: string, tone: string}>  $tags
     * @param  list<string>  $actions
     */
    public function __construct(
        public string $key,
        public string $state,
        public string $date,
        public string $description,
        public int $level,
        public ?string $unit,
        public string $amount,
        public array $tags = [],
        public ?int $lineId = null,
        public array $actions = [],
        public ?string $reference = null,
        public ?int $paymentId = null,
        public ?string $refundable = null,
        public bool $canDownloadReceipt = false,
        public ?string $kind = null,
        public bool $printable = false,
        public ?int $priceUnitId = null,
        public ?int $priceNightId = null,
        public ?string $postedDate = null,
        public ?string $methodType = null,
        public ?string $receivedOn = null,
        public ?string $notes = null,
        public ?FolioOptionData $onFolio = null,
        public ?FolioOptionData $pairFolio = null,
    ) {}
}
