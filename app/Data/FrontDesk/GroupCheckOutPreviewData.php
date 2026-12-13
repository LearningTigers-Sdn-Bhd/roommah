<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Complete read-only preview payload for group check-out.
 */
final readonly class GroupCheckOutPreviewData
{
    /**
     * @param  list<GroupCheckOutRowData>  $rows
     * @param  list<string>  $alreadyOut
     * @param  list<string>  $alreadyCancelled
     * @param  list<array{id: int, name: string, type: string, requires_reference: bool}>  $paymentMethods
     * @param  list<GroupCheckOutOpenFolioData>  $openFolios
     */
    public function __construct(
        public array $rows,
        public array $alreadyOut,
        public array $alreadyCancelled,
        public ?GroupCheckOutMasterData $master,
        public GroupCheckOutSummaryData $summary,
        public array $paymentMethods,
        public ?string $error = null,
        public ?UnitAuditPendingData $auditPending = null,
        public array $openFolios = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rows' => array_map(static fn (GroupCheckOutRowData $row): array => $row->toArray(), $this->rows),
            'already_out' => $this->alreadyOut,
            'already_cancelled' => $this->alreadyCancelled,
            'master' => $this->master?->toArray(),
            'summary' => $this->summary->toArray(),
            'payment_methods' => $this->paymentMethods,
            'error' => $this->error,
            'audit_pending' => $this->auditPending?->toArray(),
            'open_folios' => array_map(static fn (GroupCheckOutOpenFolioData $folio): array => $folio->toArray(), $this->openFolios),
        ];
    }
}
