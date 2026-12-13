<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Aggregated preview totals for the selected group check-out choices.
 */
final readonly class GroupCheckOutSummaryData
{
    public function __construct(
        public string $collectTotal,
        public string $refundTotal,
        public string $moveTotal,
        public int $checkOutCount,
        public int $settleCount,
        public ?string $projectedMasterBalance,
        public ?string $onePaymentTotal,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'collect_total' => $this->collectTotal,
            'refund_total' => $this->refundTotal,
            'move_total' => $this->moveTotal,
            'check_out_count' => $this->checkOutCount,
            'settle_count' => $this->settleCount,
            'projected_master_balance' => $this->projectedMasterBalance,
            'one_payment_total' => $this->onePaymentTotal,
        ];
    }
}
