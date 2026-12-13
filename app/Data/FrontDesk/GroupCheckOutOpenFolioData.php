<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Open Master or ThirdParty folio with a non-zero balance shown on group check-out.
 */
final readonly class GroupCheckOutOpenFolioData
{
    public function __construct(
        public int $folioId,
        public string $type,
        public string $label,
        public string $balance,
        public ?string $companyName,
        public bool $canRecordPayment,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'folio_id' => $this->folioId,
            'type' => $this->type,
            'label' => $this->label,
            'balance' => $this->balance,
            'company_name' => $this->companyName,
            'can_record_payment' => $this->canRecordPayment,
        ];
    }
}
