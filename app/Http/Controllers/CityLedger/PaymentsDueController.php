<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Services\CityLedger\AgentPaymentsDue;
use Inertia\Inertia;
use Inertia\Response;

final class PaymentsDueController extends Controller
{
    public function __invoke(Property $property, AgentPaymentsDue $due): Response
    {
        return Inertia::render('city-ledger/payments-due', [
            'rows' => $due->forProperty($property),
            'currency' => $property->settings?->currency,
        ]);
    }
}
