<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Data\CityLedger\NewArPaymentData;
use App\Enums\BusinessDates\DocumentType;
use App\Enums\Catalogues\PaymentMethodType;
use App\Models\Catalogues\PaymentMethod;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\CityLedger\ArPaymentResult;
use App\Services\Folio\OpenBusinessDate;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Records money a company paid into its city ledger account. The company row is locked first and every check runs
 * before the first write. The receipt number comes from the shared Receipt sequence. A repeated key returns the
 * original payment; the same key with a different payload is refused. Allocating the oldest invoices happens in the
 * same transaction when asked.
 */
final class RecordArPayment
{
    public function __construct(
        private OpenBusinessDate $businessDate,
        private NextDocumentNumber $nextDocumentNumber,
        private AutoAllocateArPayment $autoAllocate,
    ) {}

    public function __invoke(User $actor, Company $company, NewArPaymentData $data, bool $allocate = false): ArPaymentResult
    {
        return DB::transaction(function () use ($actor, $company, $data, $allocate): ArPaymentResult {
            $locked = Company::query()->where('property_id', $company->property_id)->lockForUpdate()->findOrFail($company->id);

            // Keys are unique across companies. Serialize before the lookup, including cross-company retries.
            $businessDate = $this->businessDate->lockForProperty($locked->property_id);

            $existing = ArPayment::query()
                ->where('property_id', $locked->property_id)
                ->where('idempotency_key', $data->idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing->company_id === $locked->id && $existing->auto_allocate === $allocate && $this->samePayload($existing, $data)
                    ? ArPaymentResult::replayed($existing)
                    : ArPaymentResult::refused(ArPaymentResult::REFUSAL_IDEMPOTENCY_CONFLICT);
            }

            if ($businessDate === null) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $method = PaymentMethod::query()
                ->where('property_id', $locked->property_id)
                ->active()
                ->whereNotIn('type', [PaymentMethodType::OtaCollected->value, PaymentMethodType::DirectBill->value, PaymentMethodType::Online->value])
                ->find($data->paymentMethodId);

            if (! $method instanceof PaymentMethod) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
            }

            if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $data->amount) !== 1 || BigDecimal::of($data->amount)->isNegativeOrZero()) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_AMOUNT_INVALID);
            }

            $reference = filled($data->reference) ? trim((string) $data->reference) : null;

            if ($method->requires_reference && $reference === null) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_REFERENCE_REQUIRED);
            }

            $receivedOn = $data->receivedOn?->startOfDay() ?? $businessDate;

            if ($receivedOn->gt($businessDate)) {
                return ArPaymentResult::refused(ArPaymentResult::REFUSAL_DATE_IN_FUTURE);
            }

            $payment = new ArPayment([
                'company_id' => $locked->id,
                'payment_method_id' => $method->id,
                'amount' => (string) BigDecimal::of($data->amount)->toScale(2),
                'received_on' => $receivedOn,
                'posted_on' => $businessDate,
                'auto_allocate' => $allocate,
                'reference' => $reference,
                'notes' => filled($data->notes) ? trim((string) $data->notes) : null,
                'receipt_number' => ($this->nextDocumentNumber)($locked->property, DocumentType::Receipt)->reference,
                'idempotency_key' => $data->idempotencyKey,
                'received_by' => $actor->id,
            ]);
            $payment->property_id = $locked->property_id;
            $payment->save();
            $payment->refresh();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('ar_payment.recorded')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'ar_payment_id' => $payment->id,
                    'receipt_number' => $payment->receipt_number,
                    'payment_method_id' => $method->id,
                    'amount' => $payment->amount,
                    'received_on' => $receivedOn->toDateString(),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('City ledger payment recorded');

            if (! $allocate) {
                return ArPaymentResult::done($payment);
            }

            $allocated = ($this->autoAllocate)($actor, $payment);

            return ArPaymentResult::done($payment, $allocated->allocations);
        });
    }

    /**
     * A reused key must describe the same money. The received date is compared only when the caller sent one,
     * because an empty date means the business date at the time of the first request.
     */
    private function samePayload(ArPayment $payment, NewArPaymentData $data): bool
    {
        $reference = filled($data->reference) ? trim((string) $data->reference) : null;

        return $payment->payment_method_id === $data->paymentMethodId
            && BigDecimal::of((string) $payment->amount)->isEqualTo(BigDecimal::of($data->amount)->toScale(2))
            && $payment->reference === $reference
            && $payment->notes === (filled($data->notes) ? trim((string) $data->notes) : null)
            && ($data->receivedOn === null || $payment->received_on->isSameDay($data->receivedOn));
    }
}
