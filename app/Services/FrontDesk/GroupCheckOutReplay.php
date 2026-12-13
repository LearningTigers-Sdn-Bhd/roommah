<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Catalogues\TransactionKind;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;

/**
 * SEC-14 scoped replay and ownership verifier for CheckOutGroup.
 *
 * Every idempotency lookup is strictly scoped to property_id and verifies reservation, folio,
 * posting_group, payment ownership, and exact amount. Never uses unscoped LIKE prefix matching.
 */
final class GroupCheckOutReplay
{
    public static function paymentScopeKey(int $propertyId, int $reservationId, int $unitId, string $rawKey): string
    {
        return sprintf('gco:p%d:r%d:u%d:pay:%s', $propertyId, $reservationId, $unitId, $rawKey);
    }

    public static function onePaymentScopeKey(int $propertyId, int $reservationId, int $payerUnitId, string $rawKey): string
    {
        return sprintf('gco:p%d:r%d:u%d:one:%s', $propertyId, $reservationId, $payerUnitId, $rawKey);
    }

    public static function refundScopeKey(int $propertyId, int $reservationId, int $unitId, string $rawKey): string
    {
        return sprintf('gco:p%d:r%d:u%d:ref:%s', $propertyId, $reservationId, $unitId, $rawKey);
    }

    public static function moveRefundScopeKey(int $propertyId, int $reservationId, int $unitId, string $rawKey, int $paymentId): string
    {
        return sprintf('gco:p%d:r%d:u%d:mref:%s:%d', $propertyId, $reservationId, $unitId, $rawKey, $paymentId);
    }

    /**
     * Checks whether a payment idempotency key already belongs to this exact property, reservation,
     * folio, posting_group, and amount. Returns:
     * - ['status' => 'none', 'payment' => null] when unused
     * - ['status' => 'replay', 'payment' => Payment] when a verified matching replay exists
     * - ['status' => 'conflict', 'payment' => null] when the key exists in this property on a different
     *   reservation, folio, posting_group, or amount.
     *
     * @return array{status: 'none'|'replay'|'conflict', payment: Payment|null}
     */
    public function verifyPaymentKey(
        Reservation $reservation,
        ?Folio $expectedFolio,
        string $scopedKey,
        string $rawKey,
        BigDecimal $expectedAmount,
    ): array {
        $propertyId = $reservation->property_id;
        $candidateKeys = array_values(array_unique(['payment:'.$scopedKey, 'payment:'.$rawKey]));

        $line = FolioLine::query()
            ->where('property_id', $propertyId)
            ->whereIn('idempotency_key', $candidateKeys)
            ->orderBy('id')
            ->first();

        if ($line === null) {
            return ['status' => 'none', 'payment' => null];
        }

        if ($line->idempotency_key !== 'payment:'.$scopedKey || $line->kind !== TransactionKind::Payment) {
            return ['status' => 'conflict', 'payment' => null];
        }

        $folio = Folio::query()->where('property_id', $propertyId)->find($line->folio_id);

        if ($folio === null || $folio->reservation_id !== $reservation->id) {
            return ['status' => 'conflict', 'payment' => null];
        }

        if ($expectedFolio !== null && $folio->id !== $expectedFolio->id) {
            return ['status' => 'conflict', 'payment' => null];
        }

        if (! $this->postingGroupOwnedByFolio($propertyId, $folio->id, $line->posting_group)) {
            return ['status' => 'conflict', 'payment' => null];
        }

        $payment = Payment::query()
            ->where('property_id', $propertyId)
            ->where('folio_id', $folio->id)
            ->where('folio_line_id', $line->id)
            ->whereNull('refund_of_id')
            ->first();

        if ($payment === null) {
            return ['status' => 'conflict', 'payment' => null];
        }

        // Verify exact posted payment amount (net of surcharge lines if any: folio_line->amount is negative payment principal).
        $postedPrincipal = BigDecimal::of((string) $line->amount)->abs();

        if (! $postedPrincipal->isEqualTo($expectedAmount)) {
            return ['status' => 'conflict', 'payment' => null];
        }

        return ['status' => 'replay', 'payment' => $payment];
    }

    /**
     * Checks whether a refund key already belongs to this exact property, reservation, folio,
     * posting_group, and amount.
     *
     * @param  list<int>  $heldPaymentIds
     * @return array{status: 'none'|'replay'|'conflict', refundedTotal: BigDecimal}
     */
    public function verifyRefundKey(
        Reservation $reservation,
        Folio $expectedFolio,
        string $scopedKey,
        string $rawKey,
        array $heldPaymentIds,
        BigDecimal $expectedAmount,
    ): array {
        $propertyId = $reservation->property_id;
        $candidateKeys = ['refund:'.$scopedKey, 'refund:'.$rawKey];

        foreach ($heldPaymentIds as $paymentId) {
            $candidateKeys[] = 'refund:'.$scopedKey.':'.$paymentId;
            $candidateKeys[] = 'refund:'.$rawKey.':'.$paymentId;
        }

        $lines = FolioLine::query()
            ->where('property_id', $propertyId)
            ->whereIn('idempotency_key', array_values(array_unique($candidateKeys)))
            ->orderBy('id')
            ->get();

        if ($lines->isEmpty()) {
            return ['status' => 'none', 'refundedTotal' => BigDecimal::zero()];
        }

        $total = BigDecimal::zero();

        foreach ($lines as $line) {
            if ($line->folio_id !== $expectedFolio->id || $line->kind !== TransactionKind::Payment) {
                return ['status' => 'conflict', 'refundedTotal' => BigDecimal::zero()];
            }

            if (! $this->postingGroupOwnedByFolio($propertyId, $expectedFolio->id, $line->posting_group)) {
                return ['status' => 'conflict', 'refundedTotal' => BigDecimal::zero()];
            }

            $refund = Payment::query()
                ->where('property_id', $propertyId)
                ->where('folio_id', $expectedFolio->id)
                ->where('folio_line_id', $line->id)
                ->whereNotNull('refund_of_id')
                ->first();

            if ($refund === null) {
                return ['status' => 'conflict', 'refundedTotal' => BigDecimal::zero()];
            }

            $total = $total->plus((string) $refund->amount);
        }

        if (! $total->isEqualTo($expectedAmount)) {
            return ['status' => 'conflict', 'refundedTotal' => BigDecimal::zero()];
        }

        return ['status' => 'replay', 'refundedTotal' => $total];
    }

    private function postingGroupOwnedByFolio(int $propertyId, int $folioId, ?string $postingGroup): bool
    {
        if ($postingGroup === null || $postingGroup === '') {
            return false;
        }

        return ! FolioLine::query()
            ->where('posting_group', $postingGroup)
            ->where(static fn ($q) => $q->where('property_id', '!=', $propertyId)->orWhere('folio_id', '!=', $folioId))
            ->exists();
    }
}
