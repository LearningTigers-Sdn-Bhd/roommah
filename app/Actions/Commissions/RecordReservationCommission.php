<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\CommissionService;
use App\Models\Commissions\CommissionEntry;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RecordReservationCommission
{
    public function __construct(private PostCommissionEntry $post, private ReverseCommissionEntry $reverse) {}

    public function __invoke(Reservation $reservation, CommissionService $service, BigDecimal $base, string $departure): void
    {
        $covered = DB::table('property_commission_periods')->where('property_id', $reservation->property_id)
            ->where('service', $service->value)->where('starts_on', '<=', $departure)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $departure))->exists();
        if (! $covered || $reservation->created_at === null) {
            return;
        }

        $rate = DB::table('commission_rates')->where('service', $service->value)
            ->where('effective_from', '<=', $reservation->created_at->toDateString())->orderByDesc('effective_from')->value('rate');
        if (! is_string($rate)) {
            return;
        }

        $this->reconcile($reservation, $service, $base, $rate);
    }

    private function reconcile(Reservation $reservation, CommissionService $service, BigDecimal $base, string $rate): void
    {
        $wanted = $base->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HalfUp)->negated();
        $entries = CommissionEntry::query()->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)->where('type', CommissionEntryType::Commission)->where('service', $service)->get();
        $current = $entries->reduce(fn (BigDecimal $sum, CommissionEntry $entry): BigDecimal => $sum->plus($entry->amount), BigDecimal::zero());
        if ($current->isEqualTo($wanted)) {
            return;
        }

        $reversed = $entries->pluck('reverses_entry_id')->filter()->flip();
        $originals = $entries->whereNull('reverses_entry_id');
        foreach ($originals as $entry) {
            if (! $reversed->has($entry->id)) {
                ($this->reverse)($reservation->property, $entry->id);
            }
        }

        if (! $wanted->isZero()) {
            ($this->post)($reservation->property, new CommissionEntryInputData(
                CommissionEntryType::Commission, Money::of($wanted, $reservation->property->settings->currency),
                reservationId: $reservation->id, service: $service, baseAmount: (string) $base, rate: $rate,
                idempotencyKey: 'commission:'.$service->value.':'.$reservation->id.':'.($originals->count() + 1),
            ));
        }
    }
}
