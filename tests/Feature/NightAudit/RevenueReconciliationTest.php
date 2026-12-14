<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\NightAudit\RunNightAudit;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use App\Notifications\NightAudit\NightAuditResultNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('the morning handoff separates custom discounts, taxes, day use, cash and refunds by posting date', function (): void {
    Notification::fake();
    $ctx = FrontDeskTestHelper::setupProperty();
    $p = $ctx['property'];
    $owner = PropertyTestHelper::addStaff($p);
    $this->travelTo(CarbonImmutable::parse('2026-06-11 03:00', 'Asia/Kuala_Lumpur'));
    $stay = FrontDeskTestHelper::createOvernightUnit($p, $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-06-10', '2026-06-11', $ctx['room101'], status: UnitStatus::CheckedIn);
    $stay['unit']->forceFill(['status' => UnitStatus::CheckedOut, 'checked_out_at' => now()])->save();
    $day = ReservationUnit::factory()->for($p)->for($stay['reservation'])->dayUse()->checkedOut()->create([
        'room_type_id' => $ctx['roomType']->id, 'rate_plan_id' => $ctx['ratePlan']->id, 'arrival_date' => '2026-06-10', 'departure_date' => '2026-06-10',
    ]);
    UnitDayUse::factory()->create(['reservation_unit_id' => $day->id, 'date' => '2026-06-10', 'room_id' => $ctx['room102']->id]);
    $folio = app(CreateFolio::class)($stay['reservation'], $stay['unit']);
    $discount = TransactionCode::factory()->for($p)->create(['kind' => TransactionKind::Adjustment, 'category' => TransactionCategory::Discount]);
    $codes = TransactionCode::query()->where('property_id', $p->id)->get()->keyBy('system_key');
    $line = function (SystemTransactionCode|TransactionCode $code, string $amount, ?int $parent = null) use ($p, $folio, $codes) {
        $tc = $code instanceof TransactionCode ? $code : $codes[$code->value];

        return FolioLine::factory()->create(['property_id' => $p->id, 'folio_id' => $folio->id, 'kind' => $tc->kind, 'transaction_code_id' => $tc->id,
            'amount' => $amount, 'unit_amount' => $amount, 'parent_line_id' => $parent, 'posting_date' => '2026-06-10', 'service_date' => '2026-06-09']);
    };
    $room = $line(SystemTransactionCode::RoomRevenue, '200.00');
    $line($discount, '-10.00', $room->id);
    $line(SystemTransactionCode::SstTax, '15.20', $room->id);
    $use = $line(SystemTransactionCode::DayUseRevenue, '120.00');
    $line($discount, '-5.00', $use->id);
    $payment = ['property_id' => $p->id, 'folio_id' => $folio->id, 'payment_method_id' => $ctx['cashMethod']->id, 'received_on' => '2026-06-10'];
    $cash = Payment::factory()->create($payment + ['folio_line_id' => $line(SystemTransactionCode::CashPayment, '-100.00')->id]);
    Payment::factory()->create($payment + ['folio_line_id' => $line(SystemTransactionCode::Refund, '25.00')->id, 'amount' => '25.00', 'refund_of_id' => $cash->id, 'receipt_number' => null]);
    $audit = app(RunNightAudit::class)($p, $ctx['businessDate']->id, AuditTrigger::Manual, $owner);
    expect($audit->status)->toBe(AuditStatus::Completed);
    $key = ['property_id' => $p->id, 'business_date' => '2026-06-10'];
    $this->assertDatabaseHas('daily_statistics', $key + ['day_use_sold' => 1, 'rooms_sold' => 1, 'adr' => '190.00', 'day_use_revenue' => '115.00']);
    $this->assertDatabaseHas('daily_revenue', $key + ['transaction_code_id' => $discount->id, 'amount' => '-15.00', 'line_count' => 2]);
    expect(DB::table('daily_revenue')->where($key)->sum('amount'))->toBe('320.20');
    Notification::assertSentTo($owner, NightAuditResultNotification::class, function ($message) use ($ctx) {
        $text = implode(' ', $message->lines);

        return str_contains($text, $ctx['cashMethod']->name.' (1) · 100.00') && str_contains($text, 'Refunds (1) · 25.00');
    });
});
