<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class UnitCheckOutPreviewData extends Data
{
    /**
     * @param  list<CheckOutRoomShareData>  $rooms
     * @param  list<int>  $otherLineIds
     * @param  list<CheckOutRefundPartData>  $refundParts
     * @param  list<UnitPendingLineData>  $pendingLines
     */
    public function __construct(
        public string $balance,
        public string $owing,
        public string $depositHeld,
        public string $refundDefault,
        public ?string $depositMethod,
        public bool $canRefund,
        public ?string $folioKey,
        public ?string $error = null,
        public bool $canCollect = false,
        public array $rooms = [],
        public array $otherLineIds = [],
        public bool $receivesScheduled = false,
        public bool $canMoveCharges = false,
        public string $refundable = '0.00',
        public array $refundParts = [],
        public string $charges = '0.00',
        public string $paid = '0.00',
        public array $pendingLines = [],
        public string $pendingTotal = '0.00',
        public string $masterBalance = '0.00',
        public string $thirdPartyBalance = '0.00',
        public string $fingerprint = '',
        public ?UnitAuditPendingData $auditPending = null,
        public bool $isEarly = false,
        public ?string $earlyFee = null,
        public bool $isOverdue = false,
    ) {}
}
