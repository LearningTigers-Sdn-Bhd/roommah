<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\Payments\PaymentMode;
use App\Exceptions\ActionRefused;
use App\Integrations\Curlec\CurlecGateway;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class SetBookingPaymentMode
{
    public function __construct(private CurlecGateway $gateway) {}

    public function __invoke(Property $property, PaymentMode $mode): void
    {
        if (! $this->gateway->isConfigured($mode)) {
            throw ActionRefused::because(__('Configure Curlec for this payment mode before switching.'));
        }

        DB::transaction(function () use ($property, $mode): void {
            $site = PropertyBookingSite::query()->where('property_id', $property->id)->lockForUpdate()->firstOrFail();
            $site->update(['payment_mode' => $mode]);
            activity()->performedOn($property)->withProperties(['mode' => $mode->value])->log('booking-website.payment-mode-changed');
        });
    }
}
