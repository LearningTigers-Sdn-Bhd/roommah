<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FolioData extends Data
{
    /**
     * @param  list<FolioRowData>  $rows
     * @param  list<FolioOptionData>  $postUnits
     * @param  list<PostFolioOptionData>  $postFolios
     * @param  list<FolioOptionData>  $postRooms
     * @param  list<array{code: string, message: string, unit_id: int|null, source_key: string|null}>  $projectionProblems
     * @param  list<OnlineRefundData>  $onlineRefunds
     */
    public function __construct(
        public string $key,
        public string $kind,
        public string $name,
        public ?string $status,
        public ?string $statusLabel,
        public ?string $number,
        public ?string $invoiceNumber,
        public ?string $balance,
        public string $scheduledTotal,
        public string $projectedTotal,
        public bool $projectionIncomplete,
        public array $projectionProblems,
        public int $lineCount,
        public array $rows,
        public bool $canPostCharge,
        public array $postUnits,
        public array $postFolios,
        public array $postRooms,
        public bool $canApplyDiscount,
        public bool $canMoveCharges,
        public bool $canClose,
        public bool $canReopen,
        public bool $canPrintVoucher,
        public bool $canPrintInvoice,
        public bool $canManageManually,
        public ?int $paymentUnitId,
        public ?string $payerCompanyName,
        public bool $canSettle,
        public ?string $creditWarning,
        public ?int $arInvoiceId,
        public ?CollectedTaxNoteData $collectedTaxNote = null,
        public array $onlineRefunds = [],
    ) {}
}
