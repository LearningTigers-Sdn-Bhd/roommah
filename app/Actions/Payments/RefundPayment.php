<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Folio\ServiceDateRange;
use App\Services\Staff\StaffProperties;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refunds or voids a completed payment. Locks open business date, folio, and original payment row
 * before checking remaining refundable value so concurrent refunds never exceed the original payment.
 */
final class RefundPayment
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private ServiceDateRange $serviceDateRange,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(
        ?User $actor,
        Payment $payment,
        string $amount,
        ?string $reference,
        string $idempotencyKey,
        ?string $serviceDate = null,
        ?int $methodId = null,
        ?string $reason = null,
        bool $void = false,
        ?string $notes = null,
        ?int $manualBatchId = null,
        bool $confirmedByCurlec = false,
    ): PaymentResult {
        if ($actor !== null && ! $this->staffProperties->mayWorkAt($actor, $payment->property_id)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }

        $key = 'refund:'.$idempotencyKey;

        try {
            return DB::transaction(fn (): PaymentResult => $this->refund(
                $actor, $payment, $amount, $reference, $key, $serviceDate, $methodId, $reason, $void, $notes, $manualBatchId, $confirmedByCurlec,
            ));
        } catch (UniqueConstraintViolationException) {
            return $this->replayExisting($payment->property_id, $payment->id, $key)
                ?? PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }
    }

    private function refund(
        ?User $actor,
        Payment $payment,
        string $amount,
        ?string $reference,
        string $key,
        ?string $serviceDate,
        ?int $methodId,
        ?string $reason,
        bool $void,
        ?string $notes,
        ?int $manualBatchId = null,
        bool $confirmedByCurlec = false,
    ): PaymentResult {
        $propertyId = $payment->property_id;
        $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

        if ($businessDate === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $folio = Folio::query()
            ->where('property_id', $propertyId)
            ->lockForUpdate()
            ->find($payment->folio_id);

        if ($folio === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }

        $current = Payment::query()
            ->where('property_id', $propertyId)
            ->where('folio_id', $folio->id)
            ->with('paymentMethod')
            ->lockForUpdate()
            ->find($payment->id);

        if ($current === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }

        $replayed = $this->replayExisting($propertyId, $current->id, $key);

        if ($replayed !== null) {
            return $replayed;
        }

        if ($current->refund_of_id !== null || $current->status !== PaymentStatus::Completed) {
            return PaymentResult::refused(PaymentResult::REFUSAL_NOT_REFUNDABLE);
        }

        if ($current->paymentMethod->type === PaymentMethodType::Online && (! $confirmedByCurlec || $methodId !== null)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_ONLINE_REFUND_ONLY);
        }

        if ($folio->status !== FolioStatus::Open) {
            return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if (preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $amount) !== 1 || ! BigDecimal::of($amount)->isPositive()) {
            return PaymentResult::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
        }

        $folio->loadMissing('property.settings');
        $property = $folio->property;
        $currency = $property->settings?->currency;

        if ($currency === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_MISSING_PRICING_CONFIG);
        }

        $refundedSum = (string) ($current->refunds()->sum('amount') ?: '0');
        $refunded = Money::of($refundedSum, $currency);
        $left = Money::of((string) $current->amount, $currency)->minus($refunded);
        $refundAmount = Money::of($amount, $currency);

        if ($void) {
            if ($refunded->isPositive()) {
                return PaymentResult::refused(PaymentResult::REFUSAL_VOID_HAS_REFUND);
            }

            if (! $refundAmount->isEqualTo(Money::of((string) $current->amount, $currency))) {
                return PaymentResult::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
            }

            $paidOn = FolioLine::query()->where('property_id', $propertyId)->whereKey($current->folio_line_id)->value('posting_date');

            if ($paidOn === null || ! $businessDate->isSameDay(CarbonImmutable::parse((string) $paidOn))) {
                return PaymentResult::refused(PaymentResult::REFUSAL_VOID_NOT_SAME_DAY);
            }
        }

        if ($refundAmount->isGreaterThan($left)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_REFUND_EXCEEDS_PAYMENT);
        }

        $targetMethodId = $methodId === $current->payment_method_id ? null : $methodId;
        $trimmedReason = filled($reason) ? trim((string) $reason) : null;

        if ($targetMethodId !== null) {
            $addable = array_map(static fn (PaymentMethodType $t): string => $t->value, PaymentMethodType::addableCases());
            $targetMethod = PaymentMethod::query()
                ->where('property_id', $propertyId)
                ->where('active', true)
                ->whereIn('type', $addable)
                ->whereHas('transactionCode', static fn ($q) => $q->where('active', true))
                ->find($targetMethodId);

            if ($targetMethod === null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
            }

            if ($actor === null || ! $actor->can(PermissionEnum::PaymentRefundOtherMethod->value)) {
                return PaymentResult::refused(PaymentResult::REFUSAL_OTHER_METHOD_NOT_ALLOWED);
            }

            if ($trimmedReason === null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_REASON_REQUIRED);
            }

            if ($targetMethod->type === PaymentMethodType::Cash && $current->paymentMethod->type !== PaymentMethodType::Cash) {
                return PaymentResult::refused(PaymentResult::REFUSAL_REFUND_METHOD_MISMATCH);
            }
        }

        $refundCode = TransactionCode::query()
            ->where('property_id', $propertyId)
            ->where('system_key', SystemTransactionCode::Refund->value)
            ->first();

        if ($refundCode === null) {
            return PaymentResult::refused(PaymentResult::REFUSAL_MISSING_TRANSACTION_CODE, 'Configure the Refund system transaction code before refunding payments.');
        }

        $folio->loadMissing('reservation');

        if ($serviceDate !== null && $folio->reservation !== null && ! $this->serviceDateRange->allows($property, $folio->reservation, $businessDate, $serviceDate)) {
            return PaymentResult::refused(PaymentResult::REFUSAL_SERVICE_DATE_INVALID);
        }

        $postingDate = $businessDate->toDateString();
        $resolvedServiceDate = $serviceDate ?? $postingDate;
        $value = (string) $refundAmount->getAmount();
        $postingGroup = (string) Str::uuid();
        $trimmedNotes = filled($notes) ? trim((string) $notes) : null;

        $line = new FolioLine([
            'transaction_code_id' => $refundCode->id,
            'kind' => TransactionKind::Payment,
            'description' => $void ? __('Void payment') : $refundCode->name,
            'notes' => $trimmedNotes,
            'quantity' => 1,
            'unit_amount' => $value,
            'amount' => $value,
        ]);
        $line->property_id = $propertyId;
        $line->folio_id = $folio->id;
        $line->posting_group = $postingGroup;
        $line->posting_date = CarbonImmutable::parse($postingDate);
        $line->service_date = CarbonImmutable::parse($resolvedServiceDate);
        $line->idempotency_key = $key;
        $line->manual_batch_id = $manualBatchId;
        $line->user_id = $actor?->id;
        $line->save();

        $refund = new Payment([
            'folio_id' => $folio->id,
            'payment_method_id' => $targetMethodId ?? $current->payment_method_id,
            'amount' => $value,
            'purpose' => $current->purpose,
            'status' => PaymentStatus::Completed,
            'reference' => filled($reference) ? trim((string) $reference) : null,
            'received_on' => CarbonImmutable::parse($resolvedServiceDate),
            'notes' => $trimmedNotes,
            'refund_of_id' => $current->id,
            'refund_reason' => $targetMethodId === null ? null : $trimmedReason,
            'voided' => $void,
            'folio_line_id' => $line->id,
            'received_by' => $actor?->id,
            'received_at' => now(),
        ]);
        $refund->property_id = $propertyId;
        $refund->save();

        activity()
            ->performedOn($folio->auditSubject())
            ->causedBy($actor)
            ->event($void ? 'payment.voided' : 'payment.refunded')
            ->withProperties([
                'property_id' => $propertyId,
                'folio_id' => $folio->id,
                'payment_id' => $current->id,
                'refund_id' => $refund->id,
                'posting_group' => $postingGroup,
                'amount' => $value,
                'payment_method_id' => $refund->payment_method_id,
                'reason' => $refund->refund_reason,
                'posting_date' => $postingDate,
                'service_date' => $resolvedServiceDate,
            ])
            ->tap(static function (Activity $activity) use ($propertyId): void {
                $activity->property_id = $propertyId;
            })
            ->log($void ? 'Payment voided' : 'Payment refunded');

        return PaymentResult::recorded($refund->refresh(), [$line->refresh()]);
    }

    private function replayExisting(int $propertyId, int $originalPaymentId, string $key): ?PaymentResult
    {
        $existing = FolioLine::query()
            ->where('property_id', $propertyId)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing === null) {
            return null;
        }

        $refund = Payment::query()
            ->where('property_id', $propertyId)
            ->where('folio_line_id', $existing->id)
            ->first();

        return $refund === null || $refund->refund_of_id !== $originalPaymentId
            ? PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND)
            : PaymentResult::replayed($refund);
    }
}
