<?php

declare(strict_types=1);

namespace App\Data\CityLedger;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ArInvoiceDetailData extends Data
{
    /**
     * @param  list<array{description: string, amount: string}>  $lines
     * @param  list<array{id: int, number: string, issuedOn: string, amount: string, reason: string|null, status: string}>  $creditNotes
     * @param  list<array{paymentId: int, receipt: string, receivedOn: string, amount: string, id: int}>  $allocations
     * @param  list<string>  $blockedBy
     */
    public function __construct(
        public int $id,
        public string $number,
        public string $type,
        public string $typeLabel,
        public int $companyId,
        public string $companyName,
        public ?int $folioId,
        public ?int $reservationId,
        public ?int $eventId,
        public ?int $originalId,
        public bool $canReopen,
        public ?string $folioNumber,
        public ?string $invoiceNumber,
        public string $issuedOn,
        public ?string $dueOn,
        public string $amount,
        public string $credited,
        public string $balance,
        public ?string $reason,
        public string $status,
        public string $statusLabel,
        public bool $overdue,
        public array $lines,
        public array $creditNotes,
        public array $allocations,
        public array $blockedBy,
        public bool $canCreditNote,
        public bool $canVoid,
    ) {}
}
