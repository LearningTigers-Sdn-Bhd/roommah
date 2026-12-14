<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Folio\FolioRowData;
use App\Data\Folio\OnlineRefundData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Payments\GatewayRefundStatus;
use App\Models\Folio\Folio;
use App\Models\Payments\GatewayRefund;
use App\Services\Payments\OnlineRefundLedger;

final readonly class FolioOnlineRefunds
{
    public function __construct(private OnlineRefundLedger $onlineRefundLedger) {}

    /**
     * @param  list<FolioRowData>  $postedRows
     * @return list<OnlineRefundData>
     */
    public function for(?Folio $folio, bool $mayRetry, array $postedRows): array
    {
        $hasOnline = array_any($postedRows, static fn (FolioRowData $row): bool => $row->methodType === PaymentMethodType::Online->value);

        if ($folio === null || ! $hasOnline) {
            return [];
        }

        return array_values($this->onlineRefundLedger->forFolio($folio)
            ->whereIn('status', [GatewayRefundStatus::Pending->value, GatewayRefundStatus::Failed->value])
            ->with(['parts.payment' => OnlineRefundLedger::withRefundSums(...)])
            ->orderBy('id')
            ->get()
            ->filter(fn (GatewayRefund $refund): bool => $refund->status === GatewayRefundStatus::Pending || $this->onlineRefundLedger->canStillRun($refund))
            ->map(static fn (GatewayRefund $refund): OnlineRefundData => new OnlineRefundData(
                id: $refund->id,
                amount: (string) $refund->amount,
                status: $refund->status->value,
                statusLabel: $refund->status->label(),
                statusTone: $refund->status->tone(),
                failureReason: $refund->failure_reason,
                canRetry: $mayRetry && $refund->status === GatewayRefundStatus::Failed,
            ))
            ->all());
    }
}
