<?php

declare(strict_types=1);

namespace App\Integrations\MyInvois;

use App\Enums\EInvoice\EInvoiceEnvironment;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use RuntimeException;

final class MyInvoisGatewayFactory
{
    public function __construct(private readonly FakeMyInvoisGateway $fake) {}

    /** Offline and fake mode never reach the network. Live mode needs the property's own Client ID and secret. */
    public function for(PropertyEInvoiceSetting $setting): MyInvoisGateway
    {
        if (config()->boolean('services.myinvois.fake')) {
            return $this->fake;
        }

        $baseUrl = $setting->environment->apiUrl();
        if ($setting->environment === EInvoiceEnvironment::Offline || $baseUrl === null) {
            throw new RuntimeException('E-invoices are offline for this property. Nothing was sent.');
        }

        if (blank($setting->client_id) || blank($setting->client_secret)) {
            throw new RuntimeException('Add the MyInvois Client ID and secret in E-invoice settings first.');
        }

        return new MyInvoisHttpGateway($baseUrl, (string) $setting->client_id, (string) $setting->client_secret);
    }
}
