<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ReservationRoomRevenue
{
    public function for(Reservation $reservation): BigDecimal
    {
        $charges = DB::table('folio_lines as charge')
            ->select('charge.id')
            ->join('folios as folio', 'folio.id', '=', 'charge.folio_id')
            ->join('transaction_codes as code', 'code.id', '=', 'charge.transaction_code_id')
            ->where('charge.property_id', $reservation->property_id)
            ->where('folio.property_id', $reservation->property_id)
            ->where('folio.reservation_id', $reservation->id)
            ->where('charge.kind', TransactionKind::Charge->value)
            ->whereIn('code.system_key', [
                SystemTransactionCode::RoomRevenue->value,
                SystemTransactionCode::CancellationRevenue->value,
                SystemTransactionCode::NoShowRevenue->value,
                SystemTransactionCode::EarlyDepartureRevenue->value,
            ]);

        $amount = DB::table('folio_lines')->where('property_id', $reservation->property_id)
            ->where(fn (Builder $lines) => $lines->whereIn('id', $charges)
                ->orWhere(fn (Builder $adjustments) => $adjustments->where('kind', TransactionKind::Adjustment->value)->whereIn('parent_line_id', $charges)))
            ->sum('amount');

        return BigDecimal::of((string) $amount)->toScale(2);
    }
}
