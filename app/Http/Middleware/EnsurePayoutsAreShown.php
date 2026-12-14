<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Commissions\PayoutVoucherStatus;
use App\Models\Commissions\PayoutVoucher;
use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Property\Property;
use App\Services\Commissions\PayoutCycle;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Payouts page is shown while a service is charged today, or once a voucher is visible.
 */
final class EnsurePayoutsAreShown
{
    public function __construct(private readonly PayoutCycle $cycle) {}

    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');
        abort_unless($property instanceof Property && $this->isShown($property), 404);

        return $next($request);
    }

    private function isShown(Property $property): bool
    {
        $today = $this->cycle->today()->toDateString();
        $chargedToday = PropertyCommissionPeriod::query()->where('property_id', $property->id)
            ->where('starts_on', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->exists();

        return $chargedToday || PayoutVoucher::query()->where('property_id', $property->id)
            ->where('status', '<>', PayoutVoucherStatus::Draft->value)->exists();
    }
}
