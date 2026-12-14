<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Payments\RecordPayment;
use App\Data\Payments\NewPaymentData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Channels\ChannelAlertEvent;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Channels\ChannelRevisionMapper;
use App\Services\Folio\FolioRouter;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Posts OTA-collected advance payments onto unit/master folios up to the amount still due after
 * previous OTA-collected payments (net of refunds). Failures open an alert instead of blocking the booking.
 */
final class PostOtaCollectedPayment
{
    public function __construct(
        private ChannelRevisionMapper $mapper,
        private FolioRouter $folioRouter,
        private RecordPayment $recordPayment,
        private RecordChannelAlert $recordChannelAlert,
    ) {}

    public function __invoke(User $actor, Reservation $reservation, ChannelBookingRevision $revision): void
    {
        $otaPayment = $this->mapper->otaPayment($revision->payload, $revision->channelProperty);

        if ($otaPayment === null) {
            return;
        }

        $collected = $this->collected($reservation);
        $due = BigDecimal::of($otaPayment['amount'])->minus($collected);
        $units = $reservation->units()
            ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])
            ->orderBy('id')
            ->get()
            ->values();

        if (! $due->isPositive() || $units->isEmpty()) {
            return;
        }

        $method = PaymentMethod::query()
            ->where('property_id', $reservation->property_id)
            ->where('type', PaymentMethodType::OtaCollected)
            ->orderBy('position')
            ->orderBy('id')
            ->first();

        if ($method === null) {
            $this->alert($revision, 'method_not_available', (string) $due->toScale(2));

            return;
        }

        $shares = $collected->isZero()
            ? $this->shares($units, $otaPayment['roomAmounts'], $due)
            : [[$units->first(), $due]];

        foreach (array_values($this->byFolio($shares)) as $index => [$unit, $folio, $amount]) {
            $key = "ota-collected:{$revision->revision_id}:{$index}";
            $result = ($this->recordPayment)($actor, $reservation, $folio, $folio === null ? $unit : null, new NewPaymentData(
                paymentMethodId: $method->id,
                purpose: PaymentPurpose::Advance,
                amount: (string) $amount->toScale(2),
                reference: $otaPayment['reference'],
                idempotencyKey: $key,
                allowOtaCollected: true,
            ));

            if ($result->isRefused()) {
                $this->alert($revision, (string) $result->refusal, (string) $amount->toScale(2));
            }
        }
    }

    private function collected(Reservation $reservation): BigDecimal
    {
        $payments = Payment::query()
            ->whereHas('folio', static fn ($folios) => $folios->where('reservation_id', $reservation->id))
            ->whereHas('paymentMethod', static fn ($methods) => $methods->where('type', PaymentMethodType::OtaCollected))
            ->whereNull('refund_of_id')
            ->where('status', PaymentStatus::Completed);

        $paid = (string) (clone $payments)->sum('amount');
        $refunded = (string) Payment::query()
            ->whereIn('refund_of_id', (clone $payments)->select('id'))
            ->where('status', PaymentStatus::Completed)
            ->sum('amount');

        return BigDecimal::of($paid)->minus($refunded);
    }

    /**
     * @param  Collection<int, ReservationUnit>  $units
     * @param  list<string|null>  $roomAmounts
     * @return list<array{0: ReservationUnit, 1: BigDecimal}>
     */
    private function shares(Collection $units, array $roomAmounts, BigDecimal $due): array
    {
        $fits = count($roomAmounts) === $units->count()
            && ! in_array(null, $roomAmounts, true)
            && BigDecimal::sum(...array_map(static fn (string $amount): BigDecimal => BigDecimal::of($amount), $roomAmounts))->isLessThanOrEqualTo($due);

        if (! $fits) {
            return [[$units->first(), $due]];
        }

        $rest = $due->minus(BigDecimal::sum(...array_map(static fn (string $amount): BigDecimal => BigDecimal::of($amount), $roomAmounts)));
        $shares = [];

        foreach ($units as $index => $unit) {
            $amount = BigDecimal::of((string) $roomAmounts[$index]);
            $shares[] = [$unit, $index === 0 ? $amount->plus($rest) : $amount];
        }

        return $shares;
    }

    /**
     * @param  list<array{0: ReservationUnit, 1: BigDecimal}>  $shares
     * @return array<string, array{0: ReservationUnit, 1: Folio|null, 2: BigDecimal}>
     */
    private function byFolio(array $shares): array
    {
        $payments = [];

        foreach ($shares as [$unit, $amount]) {
            if (! $amount->isPositive()) {
                continue;
            }

            $master = $this->folioRouter->roomChargesMasterFolio($unit);
            $target = $master === null ? 'unit:'.$unit->id : 'folio:'.$master->id;
            $payments[$target] = isset($payments[$target])
                ? [$payments[$target][0], $master, $payments[$target][2]->plus($amount)]
                : [$unit, $master, $amount];
        }

        return $payments;
    }

    private function alert(ChannelBookingRevision $revision, string $refusal, string $amount): void
    {
        ($this->recordChannelAlert)($revision->channelProperty, ChannelAlertEvent::OtaPaymentNotPosted, [
            'booking_id' => $revision->external_booking_id,
            'message' => __(':amount was not posted (:code). Record it with Record payment.', ['amount' => $amount, 'code' => $refusal]),
        ]);
    }
}
