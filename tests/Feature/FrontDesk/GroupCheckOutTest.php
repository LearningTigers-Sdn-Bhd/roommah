<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostCharge;
use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\FrontDesk\CheckOutGroup;
use App\Actions\FrontDesk\CheckOutUnit;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundPayment;
use App\Data\Folio\NewChargeData;
use App\Data\FrontDesk\GroupCheckOutCollectData;
use App\Data\FrontDesk\GroupCheckOutResult;
use App\Data\FrontDesk\GroupCheckOutRow;
use App\Data\FrontDesk\OnePaymentData;
use App\Data\Payments\NewPaymentData;
use App\Enums\Catalogues\SurchargeType;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\ChargeItem;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Folio\FolioBalance;
use App\Services\FrontDesk\CheckOutRefundPool;
use App\Services\FrontDesk\CheckOutSettlement;
use App\Services\FrontDesk\GroupCheckOutPreview;
use App\Services\FrontDesk\GroupCheckOutReplay;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Process\Process;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo('2026-06-12 10:00:00');
});

function makeGroupEnv(string $businessDate = '2026-06-12'): array
{
    $setup = FrontDeskTestHelper::setupProperty($businessDate);
    $user = PropertyTestHelper::addStaff($setup['property'], DefaultRoleEnum::Owner);
    setPermissionsTeamId($setup['property']->id);

    return [...$setup, 'user' => $user];
}

/**
 * @param  list<string>  $permissions
 */
function makeLimitedStaff(Property $property, array $permissions): User
{
    $role = Role::query()->create([
        'property_id' => $property->id,
        'name' => 'Limited '.Str::random(6),
        'guard_name' => 'web',
    ]);
    $role->syncPermissions($permissions);

    return PropertyTestHelper::addStaff($property, $role);
}

function createGroupStay(array $env, string $departure = '2026-06-12', int $roomCount = 2): array
{
    $rooms = [$env['room101'], $env['room102']];
    for ($i = 2; $i < $roomCount; $i++) {
        $rooms[] = Room::factory()->for($env['property'])->for($env['roomType'])->create(['number' => '20'.$i]);
    }

    $first = FrontDeskTestHelper::createOvernightUnit(
        $env['property'], $env['roomType'], $env['ratePlan'], $env['source'], '2026-06-10', $departure, $rooms[0], status: UnitStatus::CheckedIn,
    );
    $reservation = $first['reservation'];
    $units = [$first['unit']];

    for ($i = 1; $i < $roomCount; $i++) {
        $extra = FrontDeskTestHelper::createOvernightUnit(
            $env['property'], $env['roomType'], $env['ratePlan'], $env['source'], '2026-06-10', $departure, $rooms[$i], status: UnitStatus::CheckedIn,
        );
        $extraUnit = $extra['unit'];
        $extraUnit->reservation_id = $reservation->id;
        $extraUnit->save();
        $extra['reservation']->delete();
        $units[] = $extraUnit->fresh();
    }

    return ['reservation' => $reservation->fresh(), 'units' => $units, 'rooms' => $rooms];
}

function postUnitCharge(array $env, $reservation, ReservationUnit $unit, string $amount, string $desc = 'Room charge'): Folio
{
    $item = ChargeItem::query()->where('property_id', $env['property']->id)->first()
        ?? ChargeItem::factory()->for($env['property'])->create(['active' => true, 'default_amount' => $amount]);

    $res = app(PostCharge::class)($env['user'], $unit, new NewChargeData(
        chargeItemId: $item->id,
        transactionCodeId: null,
        description: $desc,
        quantity: 1,
        unitAmount: $amount,
        idempotencyKey: 'manual:'.Str::uuid(),
    ));
    expect($res->isRefused())->toBeFalse();

    return Folio::query()->where('reservation_unit_id', $unit->id)->where('type', FolioType::Unit->value)->firstOrFail();
}

test('group checkout settles multiple rooms via individual collect, move to master, and late charge on departed unit', function (): void {
    $env = makeGroupEnv('2026-06-12');
    $group = createGroupStay($env, '2026-06-12', 3);
    [$u1, $u2, $u3] = $group['units'];
    $reservation = $group['reservation'];

    Context::addHidden(CheckOutUnit::MUTE_EMAIL_CONTEXT, true);
    $master = app(CreateFolio::class)($reservation, null, FolioType::Master);
    $f1 = postUnitCharge($env, $reservation, $u1, '200.00', 'Room 1');
    $f2 = postUnitCharge($env, $reservation, $u2, '150.00', 'Room 2');

    // Check u3 out cleanly first, then post a late minibar charge on its open folio.
    expect(app(CheckOutUnit::class)($env['user'], $u3->fresh())->isRefused())->toBeFalse();
    $f3 = postUnitCharge($env, $reservation, $u3->fresh(), '40.00', 'Late minibar');

    $preview = app(GroupCheckOutPreview::class)->forReservation($reservation, $env['user']);
    expect($preview->rows)->toHaveCount(3);
    expect($preview->master)->not->toBeNull();

    $result = app(CheckOutGroup::class)($env['user'], $reservation, [
        new GroupCheckOutRow($u1->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '200.00', null, null, (string) Str::uuid())),
        new GroupCheckOutRow($u2->id, addToMaster: true),
        new GroupCheckOutRow($u3->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '40.00', null, null, (string) Str::uuid())),
    ]);

    expect($result->succeeded)->toBeTrue();
    expect($result->checkedOutUnitIds)->toEqualCanonicalizing([$u1->id, $u2->id]);
    expect($result->settledUnitIds)->toBe([$u3->id]);
    expect($result->collectedTotal)->toBe('240.00');
    expect($result->movedTotal)->toBe('150.00');
    expect($result->paymentIds)->toHaveCount(2);

    expect($u1->fresh()->status)->toBe(UnitStatus::CheckedOut);
    expect($u2->fresh()->status)->toBe(UnitStatus::CheckedOut);
    expect($u3->fresh()->status)->toBe(UnitStatus::CheckedOut);
    expect($f1->fresh()->status)->toBe(FolioStatus::Closed);
    expect($f2->fresh()->status)->toBe(FolioStatus::Closed);
    expect($f3->fresh()->status)->toBe(FolioStatus::Closed);
    expect(app(FolioBalance::class)->forFolio($master->fresh()))->toBe('150.00');
});

test('one payment for all produces exactly one payment and replays idempotently without duplicate mutations', function (): void {
    $env = makeGroupEnv('2026-06-12');
    $group = createGroupStay($env, '2026-06-12', 2);
    [$u1, $u2] = $group['units'];
    $reservation = $group['reservation'];

    Context::addHidden(CheckOutUnit::MUTE_EMAIL_CONTEXT, true);
    $f1 = postUnitCharge($env, $reservation, $u1, '200.00', 'Room 1');
    $f2 = postUnitCharge($env, $reservation, $u2, '150.00', 'Room 2');

    $key = (string) Str::uuid();
    $rows = [
        new GroupCheckOutRow($u1->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '200.00', null, null, $key)),
        new GroupCheckOutRow($u2->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '150.00', null, null, $key)),
    ];
    $one = new OnePaymentData($u1->id, $env['cashMethod']->id, '350.00', null, 'Group settlement', $key);

    $first = app(CheckOutGroup::class)($env['user'], $reservation, $rows, $one);
    expect($first->succeeded)->toBeTrue();
    expect($first->paymentIds)->toHaveCount(1);
    expect($first->collectedTotal)->toBe('350.00');
    expect(Payment::query()->where('property_id', $env['property']->id)->count())->toBe(1);
    expect(app(FolioBalance::class)->forFolio($f1->fresh()))->toBe('0.00');
    expect(app(FolioBalance::class)->forFolio($f2->fresh()))->toBe('0.00');

    // Double-submit with exact same key replays cleanly with zero new payments or ledger lines.
    $lineCount = FolioLine::query()->where('property_id', $env['property']->id)->count();
    $replay = app(CheckOutGroup::class)($env['user'], $reservation, $rows, $one);
    expect($replay->succeeded)->toBeTrue();
    expect($replay->replayed)->toBeTrue();
    expect($replay->paymentIds)->toBe($first->paymentIds);
    expect(Payment::query()->where('property_id', $env['property']->id)->count())->toBe(1);
    expect(FolioLine::query()->where('property_id', $env['property']->id)->count())->toBe($lineCount);
});

test('card checkout retries verify original principal and method even after fee changes', function (): void {
    $env = makeGroupEnv();
    $group = createGroupStay($env, '2026-06-12', 2);
    $unit = $group['units'][0];
    $folio = postUnitCharge($env, $group['reservation'], $unit, '200.00');
    $env['cardMethod']->update([
        'surcharge_charge_item_id' => ChargeItem::query()->where('property_id', $env['property']->id)->firstOrFail()->id,
        'surcharge_type' => SurchargeType::Percent, 'surcharge_value' => '2.50',
    ]);
    $key = (string) Str::uuid();
    $submit = fn (int $method) => app(CheckOutGroup::class)($env['user'], $group['reservation'], [
        new GroupCheckOutRow($unit->id, collect: new GroupCheckOutCollectData($method, '200.00', 'ABC123', null, $key)),
    ]);
    expect($submit($env['cardMethod']->id)->succeeded)->toBeTrue();
    expect(Payment::query()->where('folio_id', $folio->id)->sole()->amount)->toBe('205.00');
    $env['cardMethod']->update(['surcharge_value' => '3.00']);
    expect($submit($env['cardMethod']->id)->replayed)->toBeTrue()
        ->and($submit($env['cashMethod']->id)->refusal)->toBe(GroupCheckOutResult::REFUSAL_IDEMPOTENCY_CONFLICT);
});

test('SEC-14 enforces property, reservation, folio, posting_group, and amount isolation on idempotency keys', function (): void {
    $envA = makeGroupEnv('2026-06-12');
    $envB = makeGroupEnv('2026-06-12');
    $sharedKey = (string) Str::uuid();

    Context::addHidden(CheckOutUnit::MUTE_EMAIL_CONTEXT, true);

    $groupA = createGroupStay($envA, '2026-06-12', 2);
    [$a1, $a2] = $groupA['units'];
    app(CheckInUnit::class)($envA['user'], $a1);
    app(CheckInUnit::class)($envA['user'], $a2);
    $folioA = postUnitCharge($envA, $groupA['reservation'], $a1, '100.00');
    postUnitCharge($envA, $groupA['reservation'], $a2, '100.00');

    setPermissionsTeamId($envA['property']->id);
    $resA = app(CheckOutGroup::class)($envA['user'], $groupA['reservation'], [
        new GroupCheckOutRow($a1->id, collect: new GroupCheckOutCollectData($envA['cashMethod']->id, '100.00', null, null, $sharedKey)),
        new GroupCheckOutRow($a2->id, collect: new GroupCheckOutCollectData($envA['cashMethod']->id, '100.00', null, null, $sharedKey)),
    ], new OnePaymentData($a1->id, $envA['cashMethod']->id, '200.00', null, null, $sharedKey));
    expect($resA->succeeded)->toBeTrue();

    // 1. Same raw idempotency key in Property B must NOT collide with or replay Property A.
    setPermissionsTeamId($envB['property']->id);
    $groupB = createGroupStay($envB, '2026-06-12', 2);
    [$b1, $b2] = $groupB['units'];
    app(CheckInUnit::class)($envB['user'], $b1);
    app(CheckInUnit::class)($envB['user'], $b2);
    $folioB = postUnitCharge($envB, $groupB['reservation'], $b1, '100.00');
    $mixed = collect([$folioB, $folioA]);
    expect((string) app(CheckOutSettlement::class)->charges($mixed))->toBe('100.00')
        ->and(app(CheckOutRefundPool::class)->heldPayments($mixed))->toBeEmpty();
    postUnitCharge($envB, $groupB['reservation'], $b2, '100.00');

    $resB = app(CheckOutGroup::class)($envB['user'], $groupB['reservation'], [
        new GroupCheckOutRow($b1->id, collect: new GroupCheckOutCollectData($envB['cashMethod']->id, '100.00', null, null, $sharedKey)),
        new GroupCheckOutRow($b2->id, collect: new GroupCheckOutCollectData($envB['cashMethod']->id, '100.00', null, null, $sharedKey)),
    ], new OnePaymentData($b1->id, $envB['cashMethod']->id, '200.00', null, null, $sharedKey));
    expect($resB->succeeded)->toBeTrue();
    expect($resB->replayed)->toBeFalse();
    expect($resB->paymentIds)->not->toBe($resA->paymentIds);

    setPermissionsTeamId($envA['property']->id);

    // 2. Unrelated direct payment with the same raw key on another reservation in Property A is refused as conflict.
    $room3 = Room::factory()->for($envA['property'])->for($envA['roomType'])->create(['number' => '303']);
    $otherInA = FrontDeskTestHelper::createOvernightUnit(
        $envA['property'], $envA['roomType'], $envA['ratePlan'], $envA['source'], '2026-06-10', '2026-06-12', $room3, status: UnitStatus::CheckedIn,
    );
    $otherUnit = $otherInA['unit'];
    $otherFolio = postUnitCharge($envA, $otherInA['reservation'], $otherUnit, '100.00');

    $rawCollision = 'raw-collision-key-12345';
    $directRes = app(RecordPayment::class)($envA['user'], $otherInA['reservation'], $otherFolio, null, new NewPaymentData(
        paymentMethodId: $envA['cashMethod']->id,
        purpose: PaymentPurpose::Settlement,
        amount: '50.00',
        reference: null,
        idempotencyKey: $rawCollision,
    ));
    expect($directRes->isRefused())->toBeFalse();

    $refund = app(RefundPayment::class)($envA['user'], $directRes->payment, '10.00', null, $rawCollision, reason: 'Direct refund');
    expect($refund->isRefused())->toBeFalse();
    $refundCheck = app(GroupCheckOutReplay::class)->verifyRefundKey(
        $otherInA['reservation'], $otherFolio,
        GroupCheckOutReplay::refundScopeKey($envA['property']->id, $otherInA['reservation']->id, $otherUnit->id, $rawCollision),
        $rawCollision, [$directRes->payment->id], BigDecimal::of('10.00'),
    );
    expect($refundCheck['status'])->toBe('conflict');

    $replayCheck = app(GroupCheckOutReplay::class)->verifyPaymentKey(
        $groupA['reservation'],
        null,
        GroupCheckOutReplay::onePaymentScopeKey($envA['property']->id, $groupA['reservation']->id, $a1->id, $rawCollision),
        $rawCollision,
        BigDecimal::of('50.00'),
        $envA['cashMethod']->id,
    );
    expect($replayCheck['status'])->toBe('conflict');

    // 3. Replaying the same reservation with a DIFFERENT amount is refused as conflict.
    $tampered = app(CheckOutGroup::class)($envA['user'], $groupA['reservation'], [
        new GroupCheckOutRow($a1->id, collect: new GroupCheckOutCollectData($envA['cashMethod']->id, '100.00', null, null, $sharedKey)),
        new GroupCheckOutRow($a2->id, collect: new GroupCheckOutCollectData($envA['cashMethod']->id, '100.00', null, null, $sharedKey)),
    ], new OnePaymentData($a1->id, $envA['cashMethod']->id, '199.00', null, null, $sharedKey));
    expect($tampered->refusal)->toBe(GroupCheckOutResult::REFUSAL_IDEMPOTENCY_CONFLICT);
});

test('group checkout refuses invalid rows, stale amounts, missing reference, unauthorized actions, and rolls back mid-flight failures', function (): void {
    $env = makeGroupEnv('2026-06-12');
    $group = createGroupStay($env, '2026-06-12', 2);
    [$u1, $u2] = $group['units'];
    $reservation = $group['reservation'];

    Context::addHidden(CheckOutUnit::MUTE_EMAIL_CONTEXT, true);
    app(CheckInUnit::class)($env['user'], $u1);
    app(CheckInUnit::class)($env['user'], $u2);
    postUnitCharge($env, $reservation, $u1, '200.00');
    postUnitCharge($env, $reservation, $u2, '150.00');

    // Duplicate unit refused.
    $dup = app(CheckOutGroup::class)($env['user'], $reservation, [
        new GroupCheckOutRow($u1->id),
        new GroupCheckOutRow($u1->id),
    ]);
    expect($dup->refusal)->toBe(GroupCheckOutResult::REFUSAL_DUPLICATE_UNIT);

    // Wrong payer refused.
    $wrongPayer = app(CheckOutGroup::class)($env['user'], $reservation, [
        new GroupCheckOutRow($u1->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '200.00', null, null, (string) Str::uuid())),
    ], new OnePaymentData($u2->id, $env['cashMethod']->id, '200.00', null, null, (string) Str::uuid()));
    expect($wrongPayer->refusal)->toBe(GroupCheckOutResult::REFUSAL_WRONG_PAYER);

    // Stale pooled amount refused.
    $stale = app(CheckOutGroup::class)($env['user'], $reservation, [
        new GroupCheckOutRow($u1->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '200.00', null, null, (string) Str::uuid())),
        new GroupCheckOutRow($u2->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '150.00', null, null, (string) Str::uuid())),
    ], new OnePaymentData($u1->id, $env['cashMethod']->id, '349.00', null, null, (string) Str::uuid()));
    expect($stale->refusal)->toBe(GroupCheckOutResult::REFUSAL_STALE_AMOUNT);

    // Card method requiring reference refuses when missing.
    $noRef = app(CheckOutGroup::class)($env['user'], $reservation, [
        new GroupCheckOutRow($u1->id, collect: new GroupCheckOutCollectData($env['cardMethod']->id, '200.00', null, null, (string) Str::uuid())),
    ]);
    expect($noRef->refusal)->toBe(GroupCheckOutResult::REFUSAL_REFERENCE_REQUIRED);

    // Mid-flight failure on unit 2 rolls back unit 1's payment and checkout completely.
    $beforePayments = Payment::query()->where('property_id', $env['property']->id)->count();
    $midFail = app(CheckOutGroup::class)($env['user'], $reservation, [
        new GroupCheckOutRow($u1->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '200.00', null, null, (string) Str::uuid())),
        new GroupCheckOutRow($u2->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '999.00', null, null, (string) Str::uuid())),
    ]);
    expect($midFail->refusal)->toBe(GroupCheckOutResult::REFUSAL_STALE_AMOUNT);
    expect($u1->fresh()->status)->toBe(UnitStatus::CheckedIn);
    expect($u2->fresh()->status)->toBe(UnitStatus::CheckedIn);
    expect(Payment::query()->where('property_id', $env['property']->id)->count())->toBe($beforePayments);

    // Unauthorized user without payment.record cannot collect.
    $limited = makeLimitedStaff($env['property'], [
        PermissionEnum::ReservationsView->value,
        PermissionEnum::FrontDeskCheckOut->value,
    ]);
    setPermissionsTeamId($env['property']->id);
    $unauth = app(CheckOutGroup::class)($limited, $reservation, [
        new GroupCheckOutRow($u1->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '200.00', null, null, (string) Str::uuid())),
    ]);
    expect($unauth->refusal)->toBe(GroupCheckOutResult::REFUSAL_UNAUTHORIZED);
});

test('group checkout HTTP routes enforce permissions, foreign isolation, malformed inputs, and receipt PDF access control', function (): void {
    $env = makeGroupEnv('2026-06-12');
    $otherEnv = makeGroupEnv('2026-06-12');
    $group = createGroupStay($env, '2026-06-12', 2);
    [$u1, $u2] = $group['units'];
    $reservation = $group['reservation'];

    Context::addHidden(CheckOutUnit::MUTE_EMAIL_CONTEXT, true);
    app(CheckInUnit::class)($env['user'], $u1);
    app(CheckInUnit::class)($env['user'], $u2);
    postUnitCharge($env, $reservation, $u1, '120.00');
    postUnitCharge($env, $reservation, $u2, '80.00');

    // Preview JSON endpoint succeeds.
    $this->actingAs($env['user'])
        ->postJson(route('reservations.check-out.preview', ['property' => $env['property'], 'reservation' => $reservation]))
        ->assertOk()
        ->assertJsonPath('summary.collect_total', '200.00');

    // Malformed scientific notation amount returns 422, never 500.
    $this->actingAs($env['user'])
        ->postJson(route('reservations.check-out.store', ['property' => $env['property'], 'reservation' => $reservation]), [
            'rows' => [[
                'unit_id' => $u1->id,
                'collect' => [
                    'payment_method_id' => $env['cashMethod']->id,
                    'amount' => '1e99999999',
                    'idempotency_key' => (string) Str::uuid(),
                ],
            ]],
        ])
        ->assertUnprocessable();

    // Foreign property reservation returns 404.
    $this->actingAs($env['user'])
        ->get(route('reservations.check-out', ['property' => $otherEnv['property'], 'reservation' => $reservation]))
        ->assertNotFound();

    // Execute checkout to get real payment receipts.
    $res = app(CheckOutGroup::class)($env['user'], $reservation, [
        new GroupCheckOutRow($u1->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '120.00', null, null, (string) Str::uuid())),
        new GroupCheckOutRow($u2->id, collect: new GroupCheckOutCollectData($env['cashMethod']->id, '80.00', null, null, (string) Str::uuid())),
    ]);
    expect($res->succeeded)->toBeTrue();

    // Receipt PDF succeeds for reservation payments.
    $this->actingAs($env['user'])
        ->get(route('reservations.check-out.receipts', [
            'property' => $env['property'],
            'reservation' => $reservation,
            'payments' => $res->paymentIds,
        ]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // Receipt PDF rejects foreign reservation payment IDs (404) and missing permission (403).
    setPermissionsTeamId($otherEnv['property']->id);
    $otherGroup = createGroupStay($otherEnv, '2026-06-12', 1);
    app(CheckInUnit::class)($otherEnv['user'], $otherGroup['units'][0]);
    postUnitCharge($otherEnv, $otherGroup['reservation'], $otherGroup['units'][0], '50.00');
    $otherRes = app(CheckOutGroup::class)($otherEnv['user'], $otherGroup['reservation'], [
        new GroupCheckOutRow($otherGroup['units'][0]->id, collect: new GroupCheckOutCollectData($otherEnv['cashMethod']->id, '50.00', null, null, (string) Str::uuid())),
    ]);
    setPermissionsTeamId($env['property']->id);

    $this->actingAs($env['user'])
        ->get(route('reservations.check-out.receipts', [
            'property' => $env['property'],
            'reservation' => $reservation,
            'payments' => $otherRes->paymentIds,
        ]))
        ->assertNotFound();

    $noPayUser = makeLimitedStaff($env['property'], [PermissionEnum::ReservationsView->value]);
    $this->actingAs($noPayUser)
        ->get(route('reservations.check-out.receipts', [
            'property' => $env['property'],
            'reservation' => $reservation,
            'payments' => $res->paymentIds,
        ]))
        ->assertForbidden();
});

test('check-out redirects to the completed rooms, totals and receipt IDs for this visit only', function (): void {
    $env = makeGroupEnv();
    $group = createGroupStay($env, roomCount: 1);
    $unit = $group['units'][0];
    $folio = postUnitCharge($env, $group['reservation'], $unit, '75.00');
    $route = ['property' => $env['property'], 'reservation' => $group['reservation']];
    $page = route('reservations.check-out', $route);
    $payload = ['rows' => [['unit_id' => $unit->id, 'collect' => [
        'amount' => '75.00',
        'payment_method_id' => $env['cashMethod']->id,
        'idempotency_key' => (string) Str::uuid(),
    ]]]];

    $this->actingAs($env['user'])->post(route('reservations.check-out.store', $route), $payload)->assertRedirect($page);
    $payment = Payment::query()->where('property_id', $env['property']->id)->where('folio_id', $folio->id)->sole();
    $this->get($page)->assertOk()->assertInertia(fn (Assert $view) => $view
        ->component('reservations/check-out')
        ->where('checkOut.result.checked_out_unit_ids', [$unit->id])
        ->where('checkOut.result.payment_ids', [$payment->id])
        ->where('checkOut.result.collected_total', '75.00')
        ->where('canPrintReceipts', true));
    $this->get($page)->assertInertia(fn (Assert $view) => $view->where('checkOut.result', null));
});

test('check-out results require check-out permission and a reservation in the current property', function (): void {
    $env = makeGroupEnv();
    $group = createGroupStay($env, roomCount: 1);
    $route = ['property' => $env['property'], 'reservation' => $group['reservation']];
    $viewer = makeLimitedStaff($env['property'], [PermissionEnum::ReservationsView->value]);
    $this->actingAs($viewer)->get(route('reservations.check-out', $route))->assertForbidden();
    $this->post(route('reservations.check-out.store', $route))->assertForbidden();

    $other = makeGroupEnv();
    $route['reservation'] = createGroupStay($other, roomCount: 1)['reservation'];
    $this->actingAs($env['user'])->get(route('reservations.check-out', $route))->assertNotFound();
    $this->post(route('reservations.check-out.store', $route))->assertNotFound();
});

test('two concurrent group checkout submissions with the same one-payment key record exactly one payment in PostgreSQL', function (): void {
    $key = (string) Str::uuid();
    $worker = <<<'PHP'
        require __DIR__.'/vendor/autoload.php';
        $app = require __DIR__.'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        Illuminate\Support\Facades\Context::addHidden(App\Actions\FrontDesk\CheckOutUnit::MUTE_EMAIL_CONTEXT, true);
        $actor = App\Models\User::findOrFail((int) $argv[1]);
        $res = App\Models\Reservations\Reservation::findOrFail((int) $argv[2]);
        setPermissionsTeamId($res->property_id);
        $u1 = (int) $argv[3];
        $u2 = (int) $argv[4];
        $cashId = (int) $argv[5];
        $key = (string) $argv[6];
        $result = app(App\Actions\FrontDesk\CheckOutGroup::class)(
            $actor,
            $res,
            [
                new App\Data\FrontDesk\GroupCheckOutRow($u1, collect: new App\Data\FrontDesk\GroupCheckOutCollectData($cashId, '120.00', null, null, $key)),
                new App\Data\FrontDesk\GroupCheckOutRow($u2, collect: new App\Data\FrontDesk\GroupCheckOutCollectData($cashId, '80.00', null, null, $key)),
            ],
            new App\Data\FrontDesk\OnePaymentData($u1, $cashId, '200.00', null, null, $key),
        );
        echo json_encode(['succeeded' => $result->succeeded, 'replayed' => $result->replayed, 'payments' => $result->paymentIds, 'refusal' => $result->refusal]);
    PHP;

    $setup = <<<'PHP'
        require __DIR__.'/vendor/autoload.php';
        $app = require __DIR__.'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        Illuminate\Support\Facades\Context::addHidden(App\Actions\FrontDesk\CheckOutUnit::MUTE_EMAIL_CONTEXT, true);
        $setup = Tests\Support\FrontDeskTestHelper::setupProperty('2026-06-12');
        $user = Tests\Support\PropertyTestHelper::addStaff($setup['property'], App\Enums\Staff\DefaultRoleEnum::Owner);
        setPermissionsTeamId($setup['property']->id);
        $first = Tests\Support\FrontDeskTestHelper::createOvernightUnit($setup['property'], $setup['roomType'], $setup['ratePlan'], $setup['source'], '2026-06-10', '2026-06-12', $setup['room101'], status: App\Enums\Reservations\UnitStatus::CheckedIn);
        $second = Tests\Support\FrontDeskTestHelper::createOvernightUnit($setup['property'], $setup['roomType'], $setup['ratePlan'], $setup['source'], '2026-06-10', '2026-06-12', $setup['room102'], status: App\Enums\Reservations\UnitStatus::CheckedIn);
        $second['unit']->reservation_id = $first['reservation']->id;
        $second['unit']->save();
        $second['reservation']->delete();
        $item = App\Models\Catalogues\ChargeItem::factory()->for($setup['property'])->create(['active' => true, 'default_amount' => '120.00']);
        app(App\Actions\Folio\PostCharge::class)($user, $first['unit'], new App\Data\Folio\NewChargeData($item->id, null, 'R1', 1, '120.00', 'manual:'.Illuminate\Support\Str::uuid()));
        app(App\Actions\Folio\PostCharge::class)($user, $second['unit'], new App\Data\Folio\NewChargeData($item->id, null, 'R2', 1, '80.00', 'manual:'.Illuminate\Support\Str::uuid()));
        echo json_encode([
            'property_id' => $setup['property']->id,
            'user_id' => $user->id,
            'reservation_id' => $first['reservation']->id,
            'u1' => $first['unit']->id,
            'u2' => $second['unit']->id,
            'cash_id' => $setup['cashMethod']->id,
        ]);
    PHP;

    // A parallel worker has its own database; the child processes must use it too.
    $env = ['DB_DATABASE' => (string) config('database.connections.pgsql.database')];
    $setupProc = new Process(['php', '-r', $setup], base_path(), $env);
    $setupProc->mustRun();
    /** @var array{property_id: int, user_id: int, reservation_id: int, u1: int, u2: int, cash_id: int} $ids */
    $ids = json_decode($setupProc->getOutput(), true, 512, JSON_THROW_ON_ERROR);

    try {
        $p1 = new Process(['php', '-r', $worker, '--', (string) $ids['user_id'], (string) $ids['reservation_id'], (string) $ids['u1'], (string) $ids['u2'], (string) $ids['cash_id'], $key], base_path(), $env);
        $p2 = new Process(['php', '-r', $worker, '--', (string) $ids['user_id'], (string) $ids['reservation_id'], (string) $ids['u1'], (string) $ids['u2'], (string) $ids['cash_id'], $key], base_path(), $env);

        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $out1 = json_decode($p1->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $out2 = json_decode($p2->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        expect($out1['succeeded'])->toBeTrue();
        expect($out2['succeeded'])->toBeTrue();
        expect($out1['payments'])->toHaveCount(1);
        expect($out2['payments'])->toBe($out1['payments']);

        $countCheck = new Process(['php', '-r', 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Models\Payments\Payment::where("property_id", (int) $argv[1])->count();', '--', (string) $ids['property_id']], base_path(), $env);
        $countCheck->mustRun();
        expect((int) trim($countCheck->getOutput()))->toBe(1);
    } finally {
        $cleanup = <<<'PHP'
            require __DIR__.'/vendor/autoload.php';
            $app = require __DIR__.'/bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $pid = (int) $argv[1];
            $uid = (int) $argv[2];
            $db = Illuminate\Support\Facades\DB::connection();
            $db->statement('ALTER TABLE folio_invoice_issues DISABLE TRIGGER USER');
            $db->statement('ALTER TABLE payments DISABLE TRIGGER USER');
            $db->statement('ALTER TABLE folio_lines DISABLE TRIGGER USER');
            try {
                $db->table('activity_log')->where('property_id', $pid)->orWhere('causer_id', $uid)->orWhereNull('property_id')->delete();
                $db->table('folio_invoice_issues')->where('property_id', $pid)->delete();
                $db->table('payments')->where('property_id', $pid)->delete();
                $db->table('folio_lines')->where('property_id', $pid)->delete();
                $db->table('folios')->where('property_id', $pid)->delete();
            } finally {
                $db->statement('ALTER TABLE folio_lines ENABLE TRIGGER USER');
                $db->statement('ALTER TABLE payments ENABLE TRIGGER USER');
                $db->statement('ALTER TABLE folio_invoice_issues ENABLE TRIGGER USER');
            }
            $db->table('unit_nights')->whereIn('reservation_unit_id', $db->table('reservation_units')->where('property_id', $pid)->pluck('id'))->delete();
            $db->table('unit_guests')->whereIn('reservation_unit_id', $db->table('reservation_units')->where('property_id', $pid)->pluck('id'))->delete();
            $db->table('reservation_units')->where('property_id', $pid)->delete();
            $db->table('reservations')->where('property_id', $pid)->delete();
            $db->table('guests')->where('property_id', $pid)->delete();
            $db->table('booking_sources')->where('property_id', $pid)->delete();
            $db->table('rates')->where('property_id', $pid)->delete();
            $db->table('rate_plan_room_types')->whereIn('rate_plan_id', $db->table('rate_plans')->where('property_id', $pid)->pluck('id'))->delete();
            $db->table('rate_plans')->where('property_id', $pid)->delete();
            $db->table('room_statuses')->whereIn('room_id', $db->table('rooms')->where('property_id', $pid)->pluck('id'))->delete();
            $db->table('rooms')->where('property_id', $pid)->delete();
            $db->table('room_types')->where('property_id', $pid)->delete();
            $db->table('room_groups')->where('property_id', $pid)->delete();
            $db->table('charge_items')->where('property_id', $pid)->delete();
            $db->table('payment_methods')->where('property_id', $pid)->delete();
            $db->table('room_revenue_policy_steps')->where('property_id', $pid)->delete();
            $db->table('room_revenue_policies')->where('property_id', $pid)->delete();
            $db->table('discounts')->where('property_id', $pid)->delete();
            $db->table('taxes')->where('property_id', $pid)->delete();
            $db->table('transaction_code_versions')->whereIn('transaction_code_id', $db->table('transaction_codes')->where('property_id', $pid)->pluck('id'))->delete();
            $db->table('transaction_codes')->where('property_id', $pid)->delete();
            $db->table('property_document_prefix_histories')->where('property_id', $pid)->delete();
            $db->table('business_dates')->where('property_id', $pid)->delete();
            $db->table('document_sequences')->where('property_id', $pid)->delete();
            $db->table('property_age_groups')->where('property_id', $pid)->delete();
            $db->table('property_settings')->where('property_id', $pid)->delete();
            $db->table('model_has_roles')->where('model_id', $uid)->delete();
            $db->table('property_memberships')->where('property_id', $pid)->delete();
            $db->table('roles')->where('property_id', $pid)->delete();
            $db->table('properties')->where('id', $pid)->delete();
            $db->table('users')->where('id', $uid)->delete();
        PHP;
        (new Process(['php', '-r', $cleanup, '--', (string) $ids['property_id'], (string) $ids['user_id']], base_path(), $env))->mustRun();
    }
});
