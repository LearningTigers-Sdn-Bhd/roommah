<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Models\Catalogues\Tax;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Services\FrontDesk\CheckInCollection;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

final class SelfCheckInPayment
{
    public function __construct(private readonly CheckInCollection $collection) {}

    public function shortfall(ReservationUnit $unit): string
    {
        $deposit = BigDecimal::of($unit->loadMissing('property.settings')->property->settings->security_deposit_amount ?? '0');
        $collection = $this->collection->for($unit);
        $taxes = BigDecimal::of($collection->taxesTotal)->plus($this->postedTaxes($unit));

        if (! $deposit->isPositive() && ! $taxes->isPositive()) {
            return '0.00';
        }

        $net = Payment::query()
            ->where('property_id', $unit->property_id)
            ->whereIn('folio_id', $this->unitFolios($unit))
            ->where('status', PaymentStatus::Completed)
            ->groupBy('purpose')
            ->selectRaw('purpose, SUM(CASE WHEN refund_of_id IS NULL THEN amount ELSE -amount END) AS net')
            ->toBase()
            ->pluck('net', 'purpose');

        $heldDeposit = BigDecimal::of((string) ($net[PaymentPurpose::SecurityDeposit->value] ?? '0'));
        // Security deposits cover only the configured deposit; non-deposit funds may cover either requirement.
        $depositDue = BigDecimal::max(BigDecimal::zero(), $deposit->minus($heldDeposit));
        $otherFunds = BigDecimal::of((string) ($net[PaymentPurpose::Advance->value] ?? '0'))
            ->plus((string) ($net[PaymentPurpose::Settlement->value] ?? '0'));

        return (string) BigDecimal::max(BigDecimal::zero(), $taxes->plus($depositDue)->minus($otherFunds))->toScale(2);
    }

    private function postedTaxes(ReservationUnit $unit): BigDecimal
    {
        // Posted nights are omitted by CheckInCollection. Use only the guest's booked nights and their actual tax routing.
        // Reversals are signed lines and transfers preserve the room charge's night source.
        $taxCodes = Tax::query()->select('transaction_code_id')
            ->where('property_id', $unit->property_id)
            ->where('enabled', true)
            ->where('collect_at_check_in', true);

        $amount = FolioLine::query()
            ->where('property_id', $unit->property_id)
            ->whereIn('folio_id', $this->unitFolios($unit))
            ->where('kind', TransactionKind::Tax)
            ->whereIn('transaction_code_id', $taxCodes)
            ->whereHas('parent', static fn ($line) => $line
                ->where('property_id', $unit->property_id)
                ->where('source_type', (new UnitNight)->getMorphClass())
                ->whereIn('source_id', $unit->nights()->select('id'))
                ->whereHas('transactionCode', static fn ($code) => $code->where('system_key', SystemTransactionCode::RoomRevenue)))
            ->sum('amount');

        return BigDecimal::of((string) $amount);
    }

    /** @return Builder<Folio> */
    private function unitFolios(ReservationUnit $unit): Builder
    {
        return Folio::query()->select('id')
            ->where('property_id', $unit->property_id)
            ->where('reservation_id', $unit->reservation_id)
            ->where('reservation_unit_id', $unit->id)
            ->where('type', FolioType::Unit)
            ->where('status', '<>', FolioStatus::Voided);
    }
}
