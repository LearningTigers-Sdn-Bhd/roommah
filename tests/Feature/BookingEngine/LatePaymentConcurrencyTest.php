<?php

declare(strict_types=1);

namespace Tests\Feature\BookingEngine;

use App\Actions\BookingEngine\StartBookingHoldPayment;
use App\Enums\BookingEngine\BookingHoldStatus;
use App\Enums\Payments\PaymentMode;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayEvent;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\Payment;
use App\Models\Rooms\RoomType;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\TestCase;

final class LatePaymentConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['platform_settings', 'permissions'];

    public function test_two_captured_orders_for_the_last_room_make_one_booking_and_one_refund(): void
    {
        try {
            $setup = BookingFixture::make(rooms: 1);
            $events = $this->createExpiredOrders($setup);
            $this->processTogether($setup['roomType']->id, $events);

            self::assertSame(1, $setup['property']->reservations()->count());
            self::assertSame(1, Payment::query()->where('property_id', $setup['property']->id)->count());
            self::assertSame('400.00', GatewayRefund::query()->where('property_id', $setup['property']->id)->sole()->amount);
            self::assertSame(2, GatewayEvent::query()->whereKey($events)->whereNotNull('processed_at')->count());
        } finally {
            $this->truncateTablesForAllConnections();
        }
    }

    /** @return list<int> */
    private function createExpiredOrders(array $setup): array
    {
        $ids = [];

        for ($index = 1; $index <= 2; $index++) {
            $hold = BookingHold::factory()->for($setup['property'])->for($setup['client'], 'client')->create([
                'arrival_date' => BookingFixture::ARRIVAL, 'departure_date' => BookingFixture::DEPARTURE,
                'total_amount' => '400.00', 'status' => BookingHoldStatus::Held, 'expires_at' => now()->addMinutes(20),
                'guest_name' => 'Test Guest '.$index, 'guest_email' => "guest{$index}@example.com", 'guest_nationality' => 'MY',
            ]);
            $hold->lines()->create([
                'room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id,
                'adults' => 2, 'amount' => '400.00', 'room_total' => '400.00', 'position' => 0,
            ]);
            $payment = app(StartBookingHoldPayment::class)($setup['client'], $hold)->payment;
            self::assertNotNull($payment);
            $hold->update(['expires_at' => now()->subMinute()]);
            $event = GatewayEvent::factory()->create([
                'gateway_account' => 'primary', 'mode' => PaymentMode::Test, 'event_type' => 'order.paid',
                'payload' => ['payload' => [
                    'order' => ['entity' => ['id' => $payment->order_id]],
                    'payment' => ['entity' => ['id' => 'pay_race_'.$index, 'order_id' => $payment->order_id,
                        'amount' => 40000, 'currency' => 'MYR', 'captured' => true, 'status' => 'captured']],
                ]],
            ]);
            $ids[] = $event->id;
        }

        return $ids;
    }

    /** @param list<int> $events */
    private function processTogether(int $roomType, array $events): void
    {
        $label = 'booking-race-'.getmypid();
        $connection = DB::connection();
        $workers = [];
        $connection->beginTransaction();

        try {
            RoomType::query()->lockForUpdate()->findOrFail($roomType);

            foreach ($events as $id) {
                $worker = $this->worker($label, $id);
                $worker->start();
                $workers[] = $worker;
            }

            $deadline = microtime(true) + 15;
            do {
                foreach ($workers as $worker) {
                    self::assertTrue($worker->isRunning(), $worker->getErrorOutput().$worker->getOutput());
                }
                $connection->selectOne('SELECT pg_stat_clear_snapshot()');
                $waiting = $connection->selectOne("SELECT count(*) AS total FROM pg_stat_activity WHERE application_name = ? AND wait_event_type = 'Lock'", [$label]);
                if ((int) $waiting->total === 2) {
                    break;
                }
                usleep(10000);
            } while (microtime(true) < $deadline);

            self::assertSame(2, (int) $waiting->total, 'Both independent workers must contend for the room-type lock.');
        } finally {
            $connection->rollBack();
            foreach ($workers as $worker) {
                $worker->wait();
            }
        }

        foreach ($workers as $worker) {
            self::assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
        }
    }

    private function worker(string $label, int $id): Process
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse('2026-10-14 12:00', 'UTC'));
            Illuminate\Support\Facades\DB::selectOne("SELECT set_config('application_name', ?, false)", [$argv[1]]);
            Illuminate\Support\Facades\Notification::fake();
            $app->instance(App\Integrations\Curlec\CurlecGateway::class, new Tests\Support\BookingEngine\FakeCurlecGateway);
            $event = App\Models\Payments\GatewayEvent::query()->findOrFail($argv[2]);
            exit($app->make(App\Actions\BookingEngine\ProcessCurlecEvent::class)($event) ? 0 : 1);
            PHP;

        return new Process([PHP_BINARY, '-r', $script, $label, (string) $id], base_path(), [
            'APP_KEY' => (string) config('app.key'),
            'GUEST_INDEX_KEY' => (string) config('guests.index_key'),
            'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'DB_URL' => '',
            'DB_HOST' => (string) DB::connection()->getConfig('host'), 'DB_PORT' => (string) DB::connection()->getConfig('port'),
            'DB_USERNAME' => (string) DB::connection()->getConfig('username'), 'DB_PASSWORD' => (string) DB::connection()->getConfig('password'),
            'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'array', 'APP_ENV' => 'testing',
        ], timeout: 25);
    }
}
