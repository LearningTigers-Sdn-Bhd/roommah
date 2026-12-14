<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\EInvoice\EInvoiceEnvironment;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;

final class EInvoiceTestHelper
{
    /** A live property with e-invoices on, a complete hotel and a fake LHDN. @return array{0: Property, 1: PropertyEInvoiceSetting} */
    public static function property(bool $enabled = true): array
    {
        config(['services.myinvois.fake' => true]);
        $property = PropertyTestHelper::createProperty(live: true);
        $settings = PropertyEInvoiceSetting::query()->create([
            'property_id' => $property->id,
            'enabled' => $enabled,
            'environment' => EInvoiceEnvironment::Sandbox,
            'consolidation_enabled' => true,
            'client_id' => 'client-test',
            'client_secret' => 'secret-do-not-leak',
            'certificate' => null,
            'private_key' => null,
            'supplier_name' => 'Sand Bay Resort Sdn Bhd',
            'supplier_tin' => 'C98765432100',
            'supplier_brn' => '201901012345',
            'supplier_msic' => '55101',
            'supplier_email' => 'finance@sandbay.test',
            'supplier_phone' => '+60888000000',
            'supplier_address_line1' => '1 Jalan Pantai',
            'supplier_city' => 'Kota Kinabalu',
            'supplier_postcode' => '88000',
            'supplier_state_code' => '12',
        ]);

        return [$property, $settings];
    }

    /** @return array{0: User, 1: User} Manager (view and manage) and front desk (neither). */
    public static function staff(Property $property): array
    {
        return [PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager), PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk)];
    }

    /** A closed company-billed folio with one charge of the given amount. */
    public static function closedCompanyFolio(Property $property, string $amount = '1000.00', string $number = 'RM1101-0001'): Folio
    {
        $company = CityLedgerTestHelper::company($property, [
            'name' => 'Borneo Trading Sdn Bhd', 'tin' => 'C11223344550', 'brn' => '201801098765',
            'billing_address_line1' => '5 Jalan Industri', 'billing_city' => 'Kota Kinabalu',
            'billing_postal_code' => '88100', 'billing_state_code' => '12',
            'contact_email' => 'ap@borneo.test', 'contact_phone' => '+60888111111',
        ]);
        $reservation = Reservation::factory()->create(['property_id' => $property->id]);
        $folio = CityLedgerTestHelper::companyFolio($property, $reservation, $company, $amount);
        $folio->update(['status' => 'closed', 'closed_at' => now(), 'invoice_number' => $number]);

        return $folio->refresh();
    }

    /** A closed folio billed to the guest, not a company: it goes into the monthly summary. */
    public static function closedGuestFolio(Property $property, string $amount, string $number, string $closedAt = '2026-12-10 10:00:00'): Folio
    {
        $reservation = Reservation::factory()->create(['property_id' => $property->id]);
        $folio = Folio::factory()->for($property)->for($reservation)->create(['type' => 'master', 'payer_company_id' => null]);
        CityLedgerTestHelper::postLine($folio, $amount);
        $folio->update(['status' => 'closed', 'closed_at' => $closedAt, 'invoice_number' => $number]);

        return $folio->refresh();
    }
}
