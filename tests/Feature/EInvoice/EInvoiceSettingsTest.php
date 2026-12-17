<?php

declare(strict_types=1);

use App\Features\EInvoicing;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;
use Tests\Support\EInvoiceTestHelper;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
});

it('preserves saved settings while the platform blocks e-invoicing', function (): void {
    [$property, $settings] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $this->actingAs($manager);
    $page = route('finance.e-invoices.settings.edit', $property);
    $this->get($page)->assertOk();
    Feature::for($property)->deactivate(EInvoicing::class);
    $this->get($page)->assertNotFound();
    $this->put(route('finance.e-invoices.settings.update', $property), [])->assertNotFound();
    Feature::for($property)->activate(EInvoicing::class);
    $this->get($page)->assertOk();
    expect($settings->refresh()->enabled)->toBeTrue();
});

it('shows whether each secret is saved and never the secret itself', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager, $desk] = EInvoiceTestHelper::staff($property);

    $content = $this->actingAs($manager)->get(route('finance.e-invoices.settings.edit', $property))->assertOk()->getContent();

    expect($content)->not->toContain('secret-do-not-leak')
        ->and($content)->toContain('has_client_secret');
    $this->actingAs($desk)->get(route('finance.e-invoices.settings.edit', $property))->assertForbidden();
});

it('saves a blank secret as "keep the saved one" and refuses production without the live confirmation', function (): void {
    [$property, $settings] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $payload = [
        'enabled' => true, 'consolidation_enabled' => true, 'environment' => 'production', 'client_id' => 'client-test',
        'client_secret' => '', 'supplier_name' => 'Sand Bay Resort Sdn Bhd', 'supplier_tin' => 'C98765432100',
        'supplier_brn' => '201901012345', 'supplier_msic' => '55101', 'supplier_email' => 'finance@sandbay.test',
        'supplier_phone' => '+60888000000', 'supplier_address_line1' => '1 Jalan Pantai', 'supplier_city' => 'Kota Kinabalu',
        'supplier_postcode' => '88000', 'supplier_state_code' => '12',
    ];

    $this->actingAs($manager)->put(route('finance.e-invoices.settings.update', $property), $payload)->assertRedirect();
    expect($settings->refresh()->environment->value)->toBe('sandbox');

    $this->actingAs($manager)->put(route('finance.e-invoices.settings.update', $property), [...$payload, 'live_confirmed' => true])
        ->assertRedirect(route('finance.e-invoices.settings.edit', $property));
    $saved = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->firstOrFail();
    expect($saved->client_secret)->toBe('secret-do-not-leak')
        ->and($saved->environment->value)->toBe('production');
});

it('refuses a certificate or key that OpenSSL cannot read, and a malformed month', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);

    $payload = ['enabled' => false, 'consolidation_enabled' => false, 'environment' => 'sandbox', 'certificate' => 'not a certificate'];
    $this->actingAs($manager)->put(route('finance.e-invoices.settings.update', $property), $payload)
        ->assertRedirect();
    expect(PropertyEInvoiceSetting::query()->where('property_id', $property->id)->value('certificate'))->toBeNull();

    $this->actingAs($manager)->postJson(route('finance.e-invoices.monthly.store', $property), ['month' => 'abc'])->assertUnprocessable();
    $this->actingAs($manager)->postJson(route('finance.e-invoices.monthly.store', $property), ['month' => ['2026-12']])->assertUnprocessable();
});

it('keeps client credentials out of settings and old input after validation fails', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $this->actingAs($manager)->get(route('finance.e-invoices.settings.edit', $property))
        ->assertInertia(fn ($page) => $page->missing('settings.client_id')->has('settings.has_client_id'));
    $keys = ['client_id', 'client_secret', 'certificate', 'private_key'];
    $this->put(route('finance.e-invoices.settings.update', $property), array_fill_keys($keys, 'invalid'))
        ->assertSessionHasErrors('environment');
    foreach ($keys as $key) {
        expect(session()->getOldInput($key))->toBeNull();
    }
});

it('keeps e-invoice pages off for a property with none of the permissions', function (): void {
    [$property] = EInvoiceTestHelper::property();
    [$other] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);

    $this->actingAs($manager)->get(route('finance.e-invoices.index', $property))->assertOk();
    $this->actingAs($manager)->get('/p/'.$other->code.'/finance/e-invoices')->assertNotFound();
});
