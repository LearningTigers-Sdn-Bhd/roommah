<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\TransactionCode;
use App\Models\Guests\Guest;
use App\Models\Rooms\Room;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Support\FrontDeskTestHelper;

final class ReleaseLoadSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || ! preg_match('/_test(?:_\\d+)?$/', DB::getDatabaseName())) {
            throw new LogicException('Use a dedicated PostgreSQL test database.');
        }

        DB::transaction(function (): void {
            $today = now()->startOfDay();
            $world = FrontDeskTestHelper::setupProperty($today->toDateString());
            $property = $world['property'];
            Room::factory()->count(98)->for($property)->for($world['roomType'])->create();
            $guest = Guest::factory()->for($property)->create();
            $codes = TransactionCode::query()->where('property_id', $property->id)->whereNotNull('system_key')->pluck('id', 'system_key');
            $this->dates($property->id, $today->subYearsNoOverflow(2)->toDateString(), $today->toDateString());
            $this->stays($property->id, $guest->id, $world['source']->id, $world['roomType']->id, $world['ratePlan']->id);
            $this->ledger($property->id, $world['cashMethod']->id, $codes[SystemTransactionCode::RoomRevenue->value], $codes[SystemTransactionCode::CashPayment->value]);
        });
    }

    private function dates(int $property, string $from, string $until): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO business_dates (property_id, date, status, opened_at, closed_at)
            SELECT ?, day, 'closed', day, day + interval '1 day'
            FROM generate_series(?::date, ?::date - 1, interval '1 day') AS day
            SQL, [$property, $from, $until]);
        DB::insert(<<<'SQL'
            INSERT INTO night_audits (property_id, business_date_id, trigger, status, attempt, owner_token, started_at, completed_at)
            SELECT property_id, id, 'scheduled', 'completed', 1, gen_random_uuid(), closed_at, closed_at
            FROM business_dates WHERE property_id = ? AND status = 'closed'
            SQL, [$property]);
    }

    private function stays(int $property, int $guest, int $source, int $type, int $plan): void
    {
        // Ten one-night stays per day rotate through the 100 rooms. Keep the arrival date in the synthetic reference.
        DB::insert(<<<'SQL'
            INSERT INTO reservations (property_id, reference, short_code, booker_guest_id, booking_source_id, status, created_at, updated_at)
            SELECT property_id, 'LOAD-' || date || '-' || slot, to_char(date, 'YYMMDD') || slot, ?, ?, 'completed', date, closed_at
            FROM business_dates CROSS JOIN generate_series(0, 9) AS slot
            WHERE property_id = ? AND status = 'closed'
            SQL, [$guest, $source, $property]);
        DB::insert(<<<'SQL'
            INSERT INTO reservation_units (reservation_id, property_id, room_type_id, rate_plan_id, arrival_date, departure_date,
                arrival_time, departure_time, adults, status, checked_in_at, checked_out_at)
            SELECT id, property_id, ?, ?, created_at::date, created_at::date + 1, '15:00', '11:00', 1, 'checked_out',
                created_at + interval '15 hours', created_at + interval '35 hours'
            FROM reservations WHERE property_id = ?
            SQL, [$type, $plan, $property]);
        DB::insert(<<<'SQL'
            WITH inventory AS (SELECT id, row_number() OVER (ORDER BY id) - 1 AS slot FROM rooms WHERE property_id = ?),
            stays AS (SELECT *, (row_number() OVER (ORDER BY arrival_date, id) - 1) % 100 AS slot
                FROM reservation_units WHERE property_id = ?)
            INSERT INTO unit_nights (reservation_unit_id, date, rate_plan_id, room_id, base_amount, amount)
            SELECT s.id, s.arrival_date, s.rate_plan_id, i.id, 100.00, 100.00 FROM stays s JOIN inventory i USING (slot)
            SQL, [$property, $property]);
    }

    private function ledger(int $property, int $method, int $charge, int $payment): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO folios (property_id, reservation_id, number, type, status, payer_guest_id, closed_at, created_at)
            SELECT property_id, id, 'F-' || reference, 'master', 'closed', booker_guest_id, updated_at, created_at
            FROM reservations WHERE property_id = ?
            SQL, [$property]);
        DB::insert(<<<'SQL'
            INSERT INTO folio_lines (property_id, folio_id, transaction_code_id, posting_group, kind, description, quantity,
                unit_amount, amount, posting_date, service_date, idempotency_key, created_at)
            SELECT property_id, id, code, gen_random_uuid(), kind, kind, 1, value, value, created_at::date, created_at::date,
                kind || ':' || id, created_at
            FROM folios CROSS JOIN (VALUES (?::bigint, 'charge', 100.00), (?::bigint, 'payment', -100.00)) AS entries(code, kind, value)
            WHERE property_id = ?
            SQL, [$charge, $payment, $property]);
        DB::insert(<<<'SQL'
            INSERT INTO payments (property_id, folio_id, payment_method_id, amount, purpose, status, received_on, received_at,
                receipt_number, folio_line_id)
            SELECT property_id, folio_id, ?, -amount, 'settlement', 'completed', posting_date, created_at, 'P-' || id, id
            FROM folio_lines WHERE property_id = ? AND kind = 'payment'
            SQL, [$method, $property]);
    }
}
