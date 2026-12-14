<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\CommissionService;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

final readonly class CommissionEntryInputData
{
    public function __construct(
        public CommissionEntryType $type,
        public Money $amount,
        public ?int $reservationId = null,
        public ?CommissionService $service = null,
        public ?string $baseAmount = null,
        public ?string $rate = null,
        public ?int $gatewayPaymentId = null,
        public ?int $gatewayRefundId = null,
        public ?int $reversesEntryId = null,
        public ?string $idempotencyKey = null,
        public ?string $reason = null,
        public ?CarbonImmutable $dueDate = null,
    ) {}
}
