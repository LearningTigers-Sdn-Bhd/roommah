<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Open Master folio summary on the group check-out page.
 */
final readonly class GroupCheckOutMasterData
{
    public function __construct(
        public int $folioId,
        public string $label,
        public string $balance,
        public string $payerLabel,
        public ?string $companyName,
        public bool $canSettleToCityLedger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'folio_id' => $this->folioId,
            'label' => $this->label,
            'balance' => $this->balance,
            'payer_label' => $this->payerLabel,
            'company_name' => $this->companyName,
            'can_settle_to_city_ledger' => $this->canSettleToCityLedger,
        ];
    }
}
