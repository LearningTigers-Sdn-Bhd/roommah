<?php

declare(strict_types=1);

namespace App\Http\Controllers\EInvoice;

use App\Actions\EInvoice\SaveEInvoiceSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\EInvoice\SaveEInvoiceSettingsRequest;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class EInvoiceSettingsController extends Controller
{
    /** Secrets never leave the server: the page learns only whether each one is saved. */
    public function edit(Property $property): InertiaResponse
    {
        $settings = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->first();

        return Inertia::render('finance/e-invoices/settings', [
            'settings' => [
                'enabled' => (bool) $settings?->enabled,
                'environment' => $settings?->environment->value ?? 'offline',
                'consolidation_enabled' => (bool) $settings?->consolidation_enabled,
                'has_client_id' => filled($settings?->client_id),
                'has_client_secret' => filled($settings?->client_secret),
                'has_certificate' => filled($settings?->certificate),
                'has_private_key' => filled($settings?->private_key),
                'supplier_name' => $settings?->supplier_name,
                'supplier_tin' => $settings?->supplier_tin,
                'supplier_brn' => $settings?->supplier_brn,
                'supplier_msic' => $settings?->supplier_msic,
                'supplier_email' => $settings?->supplier_email,
                'supplier_phone' => $settings?->supplier_phone,
                'supplier_address_line1' => $settings?->supplier_address_line1,
                'supplier_city' => $settings?->supplier_city,
                'supplier_postcode' => $settings?->supplier_postcode,
                'supplier_state_code' => $settings?->supplier_state_code,
            ],
        ]);
    }

    public function update(SaveEInvoiceSettingsRequest $request, Property $property, SaveEInvoiceSettings $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $property, $request->validated() + ['live_confirmed' => $request->boolean('live_confirmed')]);
        Toast::success(__('E-invoice settings saved.'));

        return to_route('finance.e-invoices.settings.edit', $property);
    }
}
