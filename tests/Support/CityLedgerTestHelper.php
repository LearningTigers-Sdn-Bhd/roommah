<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Reservations\CreateReservation;
use App\Actions\Reservations\ReservationResult;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\NewUnitData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyType;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\PaymentMethod;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared fixtures for the city ledger and portal tests.
 */
final class CityLedgerTestHelper
{
    public static function openBusinessDate(Property $property, string $date = '2026-10-14'): BusinessDate
    {
        return BusinessDate::factory()->for($property)->create([
            'date' => $date,
            'status' => BusinessDateStatus::Open,
            'opened_at' => CarbonImmutable::parse($date.' 00:05:00', 'UTC'),
        ]);
    }

    public static function company(Property $property, array $attributes = []): Company
    {
        return Company::factory()->for($property)->create([
            'type' => CompanyType::Corporate,
            'status' => CompanyStatus::Active,
            'direct_bill_enabled' => true,
            'credit_limit' => null,
            'payment_terms_days' => 30,
            ...$attributes,
        ]);
    }

    public static function companyFolio(
        Property $property,
        Reservation $reservation,
        Company $company,
        string $balance = '1000.00',
        string $type = 'master',
    ): Folio {
        $folio = Folio::factory()->for($property)->for($reservation)->create([
            'type' => $type,
            'payer_company_id' => $company->id,
        ]);

        self::postLine($folio, $balance);

        return $folio;
    }

    public static function postLine(Folio $folio, string $amount, string $description = 'Room charge', ?string $key = null): FolioLine
    {
        $code = DB::table('transaction_codes')
            ->where('property_id', $folio->property_id)
            ->where('system_key', 'room_revenue')
            ->first();

        $line = new FolioLine([
            'transaction_code_id' => $code?->id ?? DB::table('transaction_codes')->insertGetId([
                'property_id' => $folio->property_id,
                'system_key' => 'room_revenue',
                'code' => 'ROOM',
                'name' => 'Room',
                'kind' => 'charge',
                'category' => 'room',
                'is_system' => true,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]),
            'kind' => 'charge',
            'description' => $description,
            'quantity' => 1,
            'unit_amount' => $amount,
            'amount' => $amount,
        ]);
        $line->property_id = $folio->property_id;
        $line->folio_id = $folio->id;
        $line->posting_group = (string) Str::uuid();
        $line->posting_date = '2026-10-14';
        $line->service_date = '2026-10-14';
        $line->idempotency_key = $key ?? 'test-line:'.Str::uuid();
        $line->save();

        return $line;
    }

    public static function invoice(Company $company, array $attributes = []): ArInvoice
    {
        return ArInvoice::factory()->create([
            'property_id' => $company->property_id,
            'company_id' => $company->id,
            ...$attributes,
        ]);
    }

    public static function bankMethod(Property $property): PaymentMethod
    {
        return PaymentMethod::query()
            ->where('property_id', $property->id)
            ->where('type', 'bank_transfer')
            ->first()
            ?? PaymentMethod::factory()->for($property)->create([
                'name' => 'Bank transfer',
                'type' => 'bank_transfer',
                'requires_reference' => true,
                'active' => true,
            ]);
    }

    public static function payment(Company $company, array $attributes = []): ArPayment
    {
        return ArPayment::factory()->create([
            'property_id' => $company->property_id,
            'company_id' => $company->id,
            'payment_method_id' => self::bankMethod($company->property)->id,
            ...$attributes,
        ]);
    }

    /**
     * Two rooms sold at 200.00 a night on 2026-10-20 and 21 under a plan every company sees in the portal.
     *
     * @return array{roomType: RoomType, plan: RatePlan, source: BookingSource}
     */
    public static function sellableStay(Property $property): array
    {
        $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe', 'max_adults' => 2, 'max_children' => 1]);
        Room::factory()->for($property)->for($roomType)->count(2)->sequence(['number' => '101'], ['number' => '102'])->create();
        $plan = RatePlan::factory()->for($property)->create([
            'name' => 'Corporate',
            'pricing_basis' => PricingBasis::PerRoom,
            'company_access' => 'all',
            'company_in_portal' => true,
        ]);
        $plan->roomTypes()->attach($roomType->id);

        foreach (['2026-10-20', '2026-10-21'] as $date) {
            Rate::factory()->for($property)->for($plan)->for($roomType)->create(['date' => $date, 'amount' => '200.00']);
        }

        $source = BookingSource::factory()->for($property)->create(['name' => 'Company', 'type' => BookingSourceType::Company, 'is_system' => true]);

        return ['roomType' => $roomType, 'plan' => $plan, 'source' => $source];
    }

    /**
     * One room for two nights, billed to the company: 400.00.
     */
    public static function book(User $actor, Company $company, int $roomTypeId, int $ratePlanId, int $sourceId, string $departure = '2026-10-22'): ReservationResult
    {
        setPermissionsTeamId($company->property_id);

        return app(CreateReservation::class)($actor, $company->property, new NewReservationData(
            bookerGuestId: Guest::factory()->for($company->property)->create()->id,
            bookingSource: BookingSource::query()->findOrFail($sourceId),
            units: [new NewUnitData($roomTypeId, $ratePlanId, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse($departure), adults: 1)],
            companyId: $company->id,
        ));
    }

    public static function owner(Property $property): User
    {
        return PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    }
}
