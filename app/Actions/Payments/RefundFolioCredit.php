<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Exceptions\ActionRefused;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\GatewayRefundPart;
use App\Models\Payments\Payment;
use App\Models\User;
use App\Services\Folio\FolioBalance;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Payments\OnlineRefundLedger;
use App\Services\Staff\StaffProperties;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Refunds an Open folio's negative balance (credit) across its held payments (newest first, security deposits last).
 * Any part refusal throws ActionRefused so the entire transaction rolls back atomically.
 */
final class RefundFolioCredit
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private FolioBalance $folioBalance,
        private RefundHeldPayment $refundHeldPayment,
        private OnlineRefundLedger $onlineRefundLedger,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(
        User $actor,
        Folio $folio,
        string $amount,
        ?int $methodId,
        ?string $reason,
        string $idempotencyKey,
    ): PaymentResult {
        if (! $this->staffProperties->mayWorkAt($actor, $folio->property_id)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        try {
            return DB::transaction(fn (): PaymentResult => $this->refundParts($actor, $folio, $amount, $methodId, $reason, $idempotencyKey));
        } catch (ActionRefused $refused) {
            return PaymentResult::refused($refused->errorCode, $refused->getMessage());
        }
    }

    private function refundParts(
        User $actor,
        Folio $folio,
        string $amount,
        ?int $methodId,
        ?string $reason,
        string $idempotencyKey,
    ): PaymentResult {
        $propertyId = $folio->property_id;
        $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

        if ($businessDate === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $locked = Folio::query()
            ->where('property_id', $propertyId)
            ->lockForUpdate()
            ->findOrFail($folio->id);

        $payments = Payment::query()
            ->where('property_id', $propertyId)
            ->where('folio_id', $locked->id)
            ->whereNull('refund_of_id')
            ->where('status', PaymentStatus::Completed->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Check property-scoped & folio-scoped replay across candidate part keys (no unscoped LIKE).
        $candidateKeys = $payments->map(static fn (Payment $p): string => 'refund:'.$idempotencyKey.':'.$p->id)->all();

        if ($candidateKeys !== []) {
            $existingLine = FolioLine::query()
                ->where('property_id', $propertyId)
                ->where('folio_id', $locked->id)
                ->whereIn('idempotency_key', $candidateKeys)
                ->orderBy('id')
                ->first();

            if ($existingLine !== null) {
                $replayed = Payment::query()->where('property_id', $propertyId)->where('folio_line_id', $existingLine->id)->first();

                if ($replayed !== null) {
                    return PaymentResult::replayed($replayed);
                }
            }

            $onlineKeys = $payments->map(static fn (Payment $p): string => $idempotencyKey.':'.$p->id)->all();

            if (GatewayRefund::query()->where('property_id', $propertyId)->whereIn('idempotency_key', $onlineKeys)->exists()) {
                return PaymentResult::requested();
            }
        }

        if ($locked->status !== FolioStatus::Open) {
            return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if (preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $amount) !== 1 || ! BigDecimal::of($amount)->isPositive()) {
            return PaymentResult::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
        }

        $hasUnrefundable = FolioLine::query()
            ->where('property_id', $propertyId)
            ->where('folio_id', $locked->id)
            ->where('kind', TransactionKind::Payment->value)
            ->whereHas('transactionCode', static fn ($q) => $q->where('system_key', SystemTransactionCode::DirectBillPayment->value))
            ->exists();

        if ($hasUnrefundable) {
            return PaymentResult::refused(PaymentResult::REFUSAL_CREDIT_NOT_REFUNDABLE);
        }

        $balance = BigDecimal::of($this->folioBalance->forFolio($locked))->plus($this->onlineRefundLedger->pendingOnFolio($locked));
        $credit = $balance->isNegative() ? $balance->negated() : BigDecimal::zero();
        $wanted = BigDecimal::of($amount);

        $refundedByPayment = Payment::query()
            ->where('property_id', $propertyId)
            ->whereIn('refund_of_id', $payments->modelKeys())
            ->groupBy('refund_of_id')
            ->selectRaw('refund_of_id, SUM(amount)::numeric(14,2) as total')
            ->pluck('total', 'refund_of_id');

        $pendingQuery = GatewayRefundPart::query()
            ->whereIn('payment_id', $payments->modelKeys());
        OnlineRefundLedger::pendingParts($pendingQuery);
        $pendingByPayment = $pendingQuery
            ->groupBy('payment_id')
            ->selectRaw('payment_id, SUM(amount)::numeric(14,2) as total')
            ->pluck('total', 'payment_id');

        $pool = $payments
            ->map(static function (Payment $p) use ($refundedByPayment, $pendingByPayment): array {
                $left = BigDecimal::of((string) $p->amount)
                    ->minus((string) ($refundedByPayment->get($p->id) ?? '0'))
                    ->minus((string) ($pendingByPayment->get($p->id) ?? '0'));

                return ['payment' => $p, 'available' => $left];
            })
            ->filter(static fn (array $item): bool => $item['available']->isPositive())
            ->sort(static fn (array $a, array $b): int => [
                $a['payment']->purpose === PaymentPurpose::SecurityDeposit,
                $b['payment']->id,
            ] <=> [
                $b['payment']->purpose === PaymentPurpose::SecurityDeposit,
                $a['payment']->id,
            ])
            ->values();

        $held = $pool->reduce(static fn (BigDecimal $sum, array $item): BigDecimal => $sum->plus($item['available']), BigDecimal::zero());

        if (! $credit->isPositive() || $wanted->isGreaterThan($credit) || $wanted->isGreaterThan($held)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_CREDIT_NOT_REFUNDABLE);
        }

        $left = $wanted;
        $first = null;
        $requested = false;

        foreach ($pool as $item) {
            if ($left->isZero()) {
                break;
            }

            /** @var Payment $payment */
            $payment = $item['payment'];
            /** @var BigDecimal $available */
            $available = $item['available'];
            $part = $left->isLessThan($available) ? $left : $available;

            $result = ($this->refundHeldPayment)(
                actor: $actor,
                payment: $payment,
                amount: (string) $part->toScale(2),
                reference: null,
                idempotencyKey: $idempotencyKey.':'.$payment->id,
                methodId: $methodId,
                reason: $reason,
            );

            if ($result->isRefused()) {
                throw ActionRefused::because($result->message ?? '', (string) $result->refusal);
            }

            $first ??= $result->payment;
            $requested = $requested || $result->requested;
            $left = $left->minus($part);
        }

        if ($first !== null) {
            return PaymentResult::recorded($first, []);
        }

        return $requested
            ? PaymentResult::requested()
            : PaymentResult::refused(PaymentResult::REFUSAL_CREDIT_NOT_REFUNDABLE);
    }
}
