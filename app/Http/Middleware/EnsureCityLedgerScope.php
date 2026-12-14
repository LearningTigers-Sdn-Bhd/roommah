<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\CityLedger\PaymentProof;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps city ledger route models inside the property in the URL. Any other property's model answers 404,
 * including when it is reached through a nested id.
 */
final class EnsureCityLedgerScope
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        if (! $property instanceof Property) {
            abort(404);
        }

        foreach (['company', 'invoice', 'payment', 'allocation', 'proof'] as $parameter) {
            $model = $request->route($parameter);

            if ($model === null) {
                continue;
            }

            abort_unless($this->belongsTo($model, $property->id), 404);
        }

        return $next($request);
    }

    private function belongsTo(object $model, int $propertyId): bool
    {
        if ($model instanceof ArAllocation) {
            return ArPayment::query()->whereKey($model->ar_payment_id)->value('property_id') === $propertyId;
        }

        if ($model instanceof Company
            || $model instanceof ArInvoice
            || $model instanceof ArPayment
            || $model instanceof PaymentProof) {
            return $model->property_id === $propertyId;
        }

        return false;
    }
}
