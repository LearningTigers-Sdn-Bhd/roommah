<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Guests\UpdateGuest;
use App\Actions\Payments\RecordPayment;
use App\Data\FrontDesk\CheckInCollectionData;
use App\Data\FrontDesk\CollectNowData;
use App\Data\Payments\NewPaymentData;
use App\Enums\Payments\PaymentPurpose;
use App\Models\Guests\Guest;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Folio\FolioRouter;
use App\Services\FrontDesk\CheckInCollection;
use App\Services\Reservations\UnitNationality;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Checks in one unit, optionally saving missing guest nationality and collecting upfront payments atomically.
 */
final class CheckInAndCollect
{
    public function __construct(
        private CheckInUnit $checkInUnit,
        private RecordPayment $recordPayment,
        private UpdateGuest $updateGuest,
        private UnitNationality $unitNationality,
        private CheckInCollection $checkInCollection,
        private FolioRouter $folioRouter,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        ?string $nationality = null,
        bool $withoutCard = false,
        ?string $creditOverrideReason = null,
        ?CollectNowData $collect = null,
        ?CarbonImmutable $asOf = null,
        ?CarbonImmutable $stayNight = null,
    ): CheckInAndCollectResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $nationality, $withoutCard, $creditOverrideReason, $collect, $asOf, $stayNight): CheckInAndCollectResult {
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

                if ($nationality !== null && ! $this->saveNationality($actor, $locked, $nationality)) {
                    throw new UnitStayRefused(UnitStayResult::refused(UnitStayResult::REFUSAL_NATIONALITY_REQUIRED));
                }

                $billOffer = $collect !== null && ($collect->roomCharges || $collect->chargeCodeIds !== [])
                    ? $this->checkInCollection->for($locked)
                    : null;

                $stay = ($this->checkInUnit)($actor, $locked, $withoutCard, $creditOverrideReason, $asOf, $stayNight);

                if ($stay->isRefused()) {
                    throw new UnitStayRefused($stay);
                }

                $result = $collect === null
                    ? new CheckInAndCollectResult($stay)
                    : $this->collect($actor, $stay, $collect, $billOffer);

                if ($result->paymentRefusal !== null) {
                    throw new CollectNowRefused($result);
                }

                return $result;
            });
        } catch (UnitStayRefused $refused) {
            return new CheckInAndCollectResult($refused->result);
        } catch (CollectNowRefused $refused) {
            return new CheckInAndCollectResult($refused->result->stay, [], $refused->result->paymentRefusal);
        }
    }

    private function collect(User $actor, UnitStayResult $stay, CollectNowData $collect, ?CheckInCollectionData $billOffer): CheckInAndCollectResult
    {
        /** @var ReservationUnit $unit */
        $unit = $stay->unit;
        $offer = $this->checkInCollection->for($unit);
        $bill = $collect->roomCharges && $billOffer !== null && ! $billOffer->billHidden;
        $ticked = $bill || $billOffer === null ? [] : $collect->chargeCodeIds;
        $charges = $ticked !== [] ? $billOffer->chargesFor($ticked) : null;
        $masterCharges = $ticked !== [] ? $billOffer->masterChargesFor($ticked) : null;
        $holdsStay = $ticked !== [] && $billOffer->includesStay($ticked);

        $amounts = [
            'bill' => $bill && BigDecimal::of($billOffer->billTotal)->isPositive() ? $billOffer->billTotal : null,
            'charges' => $charges !== null && BigDecimal::of($charges)->isPositive() ? $charges : null,
            'master_charges' => $masterCharges !== null && BigDecimal::of($masterCharges)->isPositive() ? $masterCharges : null,
            'taxes' => ! $bill && ! $holdsStay && $collect->taxes && BigDecimal::of($offer->taxesFor($collect->taxIds))->isPositive()
                ? $offer->taxesFor($collect->taxIds)
                : null,
            'master_taxes' => ! $bill && ! $holdsStay && $collect->taxes && BigDecimal::of($offer->masterTaxesFor($collect->masterTaxIds))->isPositive()
                ? $offer->masterTaxesFor($collect->masterTaxIds)
                : null,
            'deposit' => $collect->deposit ? $offer->deposit : null,
        ];

        $totalToCollect = array_reduce(
            array_filter($amounts, static fn (?string $amt): bool => $amt !== null),
            static fn (BigDecimal $sum, string $amt): BigDecimal => $sum->plus($amt),
            BigDecimal::zero(),
        );

        if ($collect->expectedTotal !== null && ! $totalToCollect->isEqualTo($collect->expectedTotal)) {
            return new CheckInAndCollectResult($stay, [], UnitStayResult::REFUSAL_AMOUNT_CHANGED);
        }

        $payments = [];

        foreach ($amounts as $part => $amount) {
            if ($amount === null) {
                continue;
            }

            $onMaster = in_array($part, ['bill', 'master_taxes', 'master_charges'], true)
                ? $this->folioRouter->roomChargesMasterFolio($unit)
                : null;

            $result = ($this->recordPayment)(
                $actor,
                $unit->reservation,
                $onMaster,
                $onMaster === null ? $unit : null,
                new NewPaymentData(
                    paymentMethodId: $collect->paymentMethodId,
                    purpose: $part === 'deposit' ? PaymentPurpose::SecurityDeposit : PaymentPurpose::Advance,
                    amount: $amount,
                    reference: $collect->reference,
                    idempotencyKey: $collect->idempotencyKey.':'.$part,
                    guestPaysTaxes: $part === 'taxes',
                    paysUnitFolioCharges: $part === 'charges',
                ),
            );

            if ($result->isRefused()) {
                return new CheckInAndCollectResult($stay, $payments, $result->refusal);
            }

            $payments[] = $result->payment;
        }

        return new CheckInAndCollectResult(
            $stay,
            array_values(array_filter($payments, static fn (?Payment $payment): bool => $payment !== null)),
        );
    }

    private function saveNationality(User $actor, ReservationUnit $unit, string $nationality): bool
    {
        if ($this->unitNationality->for($unit) !== null) {
            return true;
        }

        $primary = $unit->guests()->where('is_primary', true)->with('guest')->first();
        $guest = $primary === null ? $unit->reservation->booker : $primary->guest;

        return $guest instanceof Guest
            && ($this->updateGuest)($actor, $guest, ['nationality_code' => $nationality]);
    }
}
