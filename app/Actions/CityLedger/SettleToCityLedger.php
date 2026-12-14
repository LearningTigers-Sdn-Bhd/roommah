<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Actions\Reservations\CloseFolio;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\TransactionCode;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceResult;
use App\Services\Folio\FolioBalance;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Payments\OnlineRefundLedger;
use App\Services\Reservations\FolioCloseGuard;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Moves the whole balance of an Open company-paid folio to the city ledger: one negative DIRECT_BILL line on the
 * business date, the folio closes with its invoice number, and the AR invoice is made, all in one transaction.
 * A repeated or concurrent attempt cannot post twice. The credit limit never refuses settlement because it adds
 * no debt.
 */
final class SettleToCityLedger
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private FolioBalance $folioBalance,
        private FolioCloseGuard $closeGuard,
        private CloseFolio $closeFolio,
        private CreateArInvoiceFromFolio $createArInvoiceFromFolio,
        private OnlineRefundLedger $onlineRefunds,
    ) {}

    public function __invoke(User $actor, Folio $folio): ArInvoiceResult
    {
        return DB::transaction(function () use ($actor, $folio): ArInvoiceResult {
            $locked = Folio::query()->where('property_id', $folio->property_id)->lockForUpdate()->findOrFail($folio->id);

            if ($locked->status !== FolioStatus::Open) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            if ($this->closeGuard->hasApplicableInHouseUnits($locked)) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_UNITS_IN_HOUSE, $this->inHouseRoomNumbers($locked));
            }

            $reservation = $locked->reservation()->first();

            if ($reservation !== null && $this->closeGuard->receivesIncomingScheduledCharges($reservation->property, $reservation, $locked)) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_RECEIVES_SCHEDULED_CHARGES);
            }

            $company = $this->companyOf($locked);

            if (! $company instanceof Company) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_NO_COMPANY_PAYER);
            }

            if ($company->status !== CompanyStatus::Active || ! $company->direct_bill_enabled) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_DIRECT_BILL_NOT_ALLOWED);
            }

            // Checked before any write: the folio could not close afterwards.
            if ($this->onlineRefunds->pendingOnFolio($locked)->isPositive()) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_ONLINE_REFUND_PENDING);
            }

            $businessDate = $this->openBusinessDate->lockForProperty($locked->property_id);

            if ($businessDate === null) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $balance = $this->folioBalance->forFolio($locked);

            if (BigDecimal::of($balance)->isNegativeOrZero()) {
                return ArInvoiceResult::refused(ArInvoiceResult::REFUSAL_NOTHING_TO_SETTLE);
            }

            $this->postSettlementLine($locked, $balance, $businessDate->toDateString(), $actor);

            $closed = ($this->closeFolio)($actor, $locked->property, $reservation, $locked);

            if ($closed->isRefused() || ! $closed->folio instanceof Folio) {
                throw new RuntimeException('A folio brought to zero must close: '.$closed->refusal);
            }

            $invoice = ($this->createArInvoiceFromFolio)($actor, $closed->folio, $balance, $businessDate);

            return ArInvoiceResult::done($invoice);
        });
    }

    private function companyOf(Folio $folio): ?Company
    {
        return $folio->payer_company_id === null
            ? null
            : Company::query()->where('property_id', $folio->property_id)->lockForUpdate()->find($folio->payer_company_id);
    }

    private function postSettlementLine(Folio $folio, string $balance, string $businessDate, User $actor): void
    {
        $code = TransactionCode::query()
            ->where('property_id', $folio->property_id)
            ->where('system_key', SystemTransactionCode::DirectBillPayment->value)
            ->firstOrFail();

        $attempt = 1 + FolioLine::query()
            ->where('folio_id', $folio->id)
            ->where('transaction_code_id', $code->id)
            ->whereNull('reversal_of_id')
            ->count();

        $line = new FolioLine([
            'transaction_code_id' => $code->id,
            'kind' => TransactionKind::Payment,
            'description' => $code->name,
            'quantity' => 1,
            'unit_amount' => '-'.$balance,
            'amount' => '-'.$balance,
        ]);
        $line->property_id = $folio->property_id;
        $line->folio_id = $folio->id;
        $line->posting_group = (string) Str::uuid();
        $line->posting_date = CarbonImmutable::parse($businessDate);
        $line->service_date = CarbonImmutable::parse($businessDate);
        $line->idempotency_key = 'city-ledger:'.$folio->id.':'.$attempt;
        $line->user_id = $actor->id;
        $line->save();
    }

    /**
     * @return list<string>
     */
    private function inHouseRoomNumbers(Folio $folio): array
    {
        return array_values($folio->reservation()->firstOrFail()->units()
            ->where('status', 'checked_in')
            ->with('nights.room:id,number')
            ->get()
            ->map(static fn ($unit): ?string => $unit->nights->first()?->room?->number)
            ->filter()
            ->values()
            ->all());
    }
}
