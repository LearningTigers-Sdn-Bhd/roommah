<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Per-unit choice submitted to group check-out preview or execution.
 */
final readonly class GroupCheckOutRow
{
    public function __construct(
        public int $unitId,
        public ?GroupCheckOutCollectData $collect = null,
        public ?string $refundAmount = null,
        public ?string $refundKey = null,
        public bool $addToMaster = false,
        public ?string $moveRefundKey = null,
    ) {}
}
