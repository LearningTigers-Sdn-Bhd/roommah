<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * The balance of every folio of a property on one date, from the immutable ledger: the sum of the lines posted on or
 * before the date, so a past date is exact. One grouped query. A payment line with no payment row counts as received;
 * a refund is a payment row with `refund_of_id`; the security deposit is the negative sum of the lines whose payment
 * purpose is SecurityDeposit, so a refund nets off. Voided folios are left out.
 */
final class FolioBalancesOnDate
{
    /**
     * @param  bool|null  $debit  True keeps folios owing, false the folios in credit, null every folio.
     * @param  list<int>|null  $folioIds
     * @return array<int, array{charges: string, received: string, refunded: string, security_deposit: string, balance: string}> By folio id
     */
    public function forDate(Property $property, string $date, ?bool $debit = null, ?array $folioIds = null): array
    {
        $query = DB::table('folio_lines')
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->leftJoin('payments', 'payments.folio_line_id', '=', 'folio_lines.id')
            ->where('folios.property_id', $property->id)
            ->where('folio_lines.property_id', $property->id)
            ->where('folios.status', '!=', FolioStatus::Voided->value)
            ->where('folio_lines.posting_date', '<=', $date)
            ->when($folioIds !== null, static fn ($q) => $q->whereIn('folios.id', $folioIds))
            ->groupBy('folios.id')
            ->selectRaw(
                'folios.id AS folio_id,'
                .' COALESCE(SUM(CASE WHEN folio_lines.kind IN (?, ?, ?) THEN folio_lines.amount ELSE 0 END), 0)::numeric(14, 2) AS charges,'
                .' COALESCE(-SUM(CASE WHEN folio_lines.kind = ? AND payments.refund_of_id IS NULL THEN folio_lines.amount ELSE 0 END), 0)::numeric(14, 2) AS received,'
                .' COALESCE(SUM(CASE WHEN payments.refund_of_id IS NOT NULL THEN folio_lines.amount ELSE 0 END), 0)::numeric(14, 2) AS refunded,'
                .' COALESCE(-SUM(CASE WHEN payments.purpose = ? THEN folio_lines.amount ELSE 0 END), 0)::numeric(14, 2) AS security_deposit,'
                .' COALESCE(SUM(folio_lines.amount), 0)::numeric(14, 2) AS balance',
                [
                    TransactionKind::Charge->value, TransactionKind::Tax->value, TransactionKind::Adjustment->value,
                    TransactionKind::Payment->value,
                    PaymentPurpose::SecurityDeposit->value,
                ],
            );

        if ($debit !== null) {
            $query->havingRaw($debit ? 'SUM(folio_lines.amount) > 0' : 'SUM(folio_lines.amount) < 0');
        }

        $balances = [];

        foreach ($query->get() as $row) {
            $balances[(int) $row->folio_id] = [
                'charges' => $this->money($row->charges),
                'received' => $this->money($row->received),
                'refunded' => $this->money($row->refunded),
                'security_deposit' => $this->money($row->security_deposit),
                'balance' => $this->money($row->balance),
            ];
        }

        return $balances;
    }

    private function money(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp);
    }
}
