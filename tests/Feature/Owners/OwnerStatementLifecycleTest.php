<?php

declare(strict_types=1);

use App\Enums\Owners\OwnerPaymentStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Owners\OwnerPayment;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\PropertyCost;
use App\Models\Owners\UnitOwner;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\OwnersTestHelper;
use Tests\Support\PropertyTestHelper;

function stUrl(Property $property, string $suffix = ''): string
{
    return '/p/'.$property->code.'/finance/owner-statements'.$suffix;
}

/**
 * March 2026 is complete (business date 10 April). Owner A holds A-1 and earned 2 x RM100.00 with RM100.00 of costs
 * over three rooms: costs 33.34, net 166.66, 70 percent = 116.66.
 *
 * @return array{property: Property, staff: User, owner: UnitOwner, rooms: list<Room>}
 */
function stWorld(): array
{
    $world = OwnersTestHelper::world(3);
    OwnersTestHelper::openDate($world['property'], '2026-04-10');
    $owner = OwnersTestHelper::owner($world['property'], 'Aisha');
    OwnersTestHelper::contract($world['property'], $owner, $world['rooms'][0], '2026-01-01');
    OwnersTestHelper::night($world['property'], $world['rooms'][0], '2026-03-02', '2026-03-04', '100.00');
    PropertyCost::factory()->for($world['property'])->create(['amount' => '100.00']);

    return [...$world, 'owner' => $owner];
}

function stIssue(Property $property, User $staff, UnitOwner $owner, int $revision = 0, string $month = '2026-03')
{
    return test()->actingAs($staff)->post(stUrl($property, '/'.$owner->id.'/'.$month.'/issue'), ['revision' => $revision]);
}

test('issuing freezes the figures and the document, and logs it once', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();

    stIssue($property, $staff, $owner)->assertRedirect();

    $statement = OwnerStatement::query()->sole();
    expect($statement->revision)->toBe(1)->and($statement->status->value)->toBe('issued')
        ->and($statement->total_revenue)->toBe('200.00')->and($statement->total_costs)->toBe('33.34')->and($statement->total_net)->toBe('166.66')
        ->and($statement->owner_amount)->toBe('116.66')->and($statement->operator_amount)->toBe('50.00')
        ->and($statement->snapshot['totals']['owner_amount'])->toBe('116.66')
        ->and(Activity::query()->where('event', 'owner-statement.issued')->count())->toBe(1);
});

test('the snapshot never holds the operator amount, guests, bookings or other owners', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'Other Owner'), Room::query()->where('number', 'A-2')->firstOrFail());

    stIssue($property, $staff, $owner);
    $json = json_encode(OwnerStatement::query()->sole()->snapshot);

    expect($json)->not->toContain('operator')->not->toContain('Other Owner')->not->toContain('guest')->not->toContain('Aisha Rahman')->not->toContain('booking');
});

test('changing bookings, costs or the share afterwards never moves an issued statement', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = stWorld();
    stIssue($property, $staff, $owner);
    $before = OwnerStatement::query()->sole()->only(['total_revenue', 'total_costs', 'owner_amount', 'snapshot']);

    OwnersTestHelper::night($property, $rooms[0], '2026-03-10', '2026-03-12', '500.00');
    PropertyCost::query()->update(['amount' => '999.00']);
    $property->settings()->update(['owner_revenue_base' => 'after_ota']);

    expect(OwnerStatement::query()->sole()->only(['total_revenue', 'total_costs', 'owner_amount', 'snapshot']))->toBe($before);
});

test('the database refuses any change to an issued statement and any delete', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    stIssue($property, $staff, $owner);
    $id = OwnerStatement::query()->sole()->id;

    expect(fn () => DB::table('owner_statements')->where('id', $id)->update(['owner_amount' => '1.00', 'operator_amount' => '165.66']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('owner_statements')->where('id', $id)->update(['snapshot' => '{}']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('owner_statements')->where('id', $id)->delete())->toThrow(QueryException::class);
});

test('issuing twice with the same revision creates one statement', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();

    stIssue($property, $staff, $owner, 0);
    stIssue($property, $staff, $owner, 0);

    expect(OwnerStatement::query()->count())->toBe(1);
});

test('a stale revision is refused with a conflict and a bad revision is a field error', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    stIssue($property, $staff, $owner, 0);

    $this->actingAs($staff)->postJson(stUrl($property, '/'.$owner->id.'/2026-03/issue'), ['revision' => 0])->assertStatus(409);
    foreach (['x', '-1', '99999999999999999999', ['1']] as $bad) {
        $this->actingAs($staff)->post(stUrl($property, '/'.$owner->id.'/2026-03/issue'), ['revision' => $bad])->assertSessionHasErrors('revision');
    }
    expect(OwnerStatement::query()->count())->toBe(1);
});

test('the current month, a future month and a month with no business date cannot be issued', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();

    stIssue($property, $staff, $owner, 0, '2026-04');
    stIssue($property, $staff, $owner, 0, '2026-09');
    expect(OwnerStatement::query()->count())->toBe(0);
});

test('an owner who held no unit in the month is refused', function () {
    ['property' => $property, 'staff' => $staff] = stWorld();
    $stranger = OwnersTestHelper::owner($property, 'Stranger');

    stIssue($property, $staff, $stranger);

    expect(OwnerStatement::query()->count())->toBe(0);
});

test('a corrected month is a new revision, the old one is superseded and history stays', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = stWorld();
    stIssue($property, $staff, $owner, 0);
    OwnersTestHelper::night($property, $rooms[0], '2026-03-10', '2026-03-11', '100.00');

    stIssue($property, $staff, $owner, 1);

    $rows = OwnerStatement::query()->orderBy('revision')->get();
    expect($rows->pluck('status.value')->all())->toBe(['superseded', 'issued'])->and($rows[0]->total_revenue)->toBe('200.00')->and($rows[1]->total_revenue)->toBe('300.00')
        ->and(Activity::query()->where('event', 'owner-statement.reissued')->count())->toBe(1);
});

test('the list shows today\'s figures and marks an issued statement out of date when data changed', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = stWorld();
    $status = fn () => $this->actingAs($staff)->get(stUrl($property, '?month=2026-03'))->viewData('page')['props']['page']['rows'][0]['status'];

    expect($status())->toBe('not_issued');
    stIssue($property, $staff, $owner);
    expect($status())->toBe('issued');
    OwnersTestHelper::night($property, $rooms[0], '2026-03-10', '2026-03-11', '100.00');
    expect($status())->toBe('out_of_date');
});

test('issue all issues what needs it, skips up-to-date statements and keeps going when one owner is refused', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = stWorld();
    $second = OwnersTestHelper::owner($property, 'Second');
    OwnersTestHelper::contract($property, $second, $rooms[1], '2026-01-01');
    stIssue($property, $staff, $owner);

    $this->actingAs($staff)->post(stUrl($property, '/2026-03/issue-all'))->assertRedirect();
    $this->actingAs($staff)->post(stUrl($property, '/2026-03/issue-all'))->assertRedirect();

    expect(OwnerStatement::query()->where('status', 'issued')->count())->toBe(2)->and(OwnerStatement::query()->count())->toBe(2);
});

test('issue all refuses an open month', function () {
    ['property' => $property, 'staff' => $staff] = stWorld();

    $this->actingAs($staff)->post(stUrl($property, '/2026-04/issue-all'));

    expect(OwnerStatement::query()->count())->toBe(0);
});

test('void keeps the row, needs a reason, and the next issue is a reissue', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    stIssue($property, $staff, $owner);
    $url = stUrl($property, '/'.$owner->id.'/2026-03/void');

    $this->actingAs($staff)->post($url, ['revision' => 1, 'reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($staff)->post($url, ['revision' => 1, 'reason' => 'Wrong costs'])->assertRedirect();

    $voided = OwnerStatement::query()->sole();
    expect($voided->status->value)->toBe('voided')->and($voided->void_reason)->toBe('Wrong costs')->and($voided->voided_by)->toBe($staff->id);

    stIssue($property, $staff, $owner, 1);
    expect(OwnerStatement::query()->orderBy('revision')->pluck('status')->map->value->all())->toBe(['voided', 'issued']);
});

test('a voided statement is not re-issued by issue all, and a void of a stale revision is refused', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    stIssue($property, $staff, $owner);
    $this->actingAs($staff)->post(stUrl($property, '/'.$owner->id.'/2026-03/void'), ['revision' => 5, 'reason' => 'x'])->assertRedirect();
    expect(OwnerStatement::query()->sole()->status->value)->toBe('issued');

    $this->actingAs($staff)->post(stUrl($property, '/'.$owner->id.'/2026-03/void'), ['revision' => 1, 'reason' => 'Wrong']);
    $this->actingAs($staff)->post(stUrl($property, '/2026-03/issue-all'));

    expect(OwnerStatement::query()->count())->toBe(1)->and(OwnerStatement::query()->sole()->status->value)->toBe('voided');
});

test('a share used by a statement cannot change, a voided statement frees it', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = stWorld();
    $contract = $owner->contracts()->sole();
    $url = '/p/'.$property->code.'/settings/unit-owners/'.$owner->id.'/units/'.$contract->id.'/share';
    stIssue($property, $staff, $owner);

    $this->actingAs($staff)->put($url, ['owner_share_percent' => '50']);
    expect($contract->refresh()->owner_share_percent)->toBe('70.00');

    $this->actingAs($staff)->post(stUrl($property, '/'.$owner->id.'/2026-03/void'), ['revision' => 1, 'reason' => 'Fix']);
    $this->actingAs($staff)->put($url, ['owner_share_percent' => '50']);
    expect($contract->refresh()->owner_share_percent)->toBe('50.00');
});

test('staff without manage cannot write, without view cannot read, another property and bad months answer 404', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    $other = stWorld();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)->get(stUrl($property))->assertForbidden();
    $this->actingAs($frontDesk)->post(stUrl($property, '/'.$owner->id.'/2026-03/issue'), ['revision' => 0])->assertForbidden();
    $this->actingAs($staff)->post(stUrl($property, '/'.$other['owner']->id.'/2026-03/issue'), ['revision' => 0])->assertNotFound();
    $this->actingAs($staff)->get(stUrl($property, '/'.$other['owner']->id.'/2026-03'))->assertNotFound();

    foreach (['2026-13', '2026-3', 'abc', '1999-03', '2026-03-01', '99999999999999999999'] as $month) {
        $this->actingAs($staff)->get(stUrl($property, '/'.$owner->id.'/'.$month))->assertNotFound();
    }
    foreach (['abc', '2026-13', '2125-01'] as $month) {
        $this->actingAs($staff)->get(stUrl($property, '?month='.$month))->assertNotFound();
    }
    $this->actingAs($staff)->get(stUrl($property, '/'.$owner->id.'/2026-03?revision=abc'))->assertNotFound();
    $this->actingAs($staff)->get(stUrl($property, '/'.$owner->id.'/2026-03?revision=7'))->assertNotFound();
});

test('the detail page shows the draft, then the frozen statement with the operator amount for staff', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    $page = fn () => $this->actingAs($staff)->get(stUrl($property, '/'.$owner->id.'/2026-03'));

    $page()->assertInertia(fn (Assert $p) => $p->component('finance/owner-statements/show')->where('detail.isDraft', true)->where('detail.statement.ownerAmount', '116.66'));
    stIssue($property, $staff, $owner);
    $page()->assertInertia(fn (Assert $p) => $p->where('detail.isDraft', false)->where('detail.operatorAmount', '50.00')->where('detail.latestRevision', 1)->where('detail.status', 'issued'));
});

test('payment needs an issued statement and keeps its history across revisions', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = stWorld();
    $url = stUrl($property, '/'.$owner->id.'/2026-03/payments');
    $this->actingAs($staff)->post($url, ['status' => 'processing']);
    expect(OwnerPayment::query()->count())->toBe(0);

    stIssue($property, $staff, $owner);
    $this->actingAs($staff)->post($url, ['status' => 'paid', 'amount' => '116.66', 'paid_on' => '2026-04-05', 'method' => 'bank_transfer', 'reference' => 'TX1'])->assertRedirect();
    OwnersTestHelper::night($property, $rooms[0], '2026-03-10', '2026-03-11', '100.00');
    stIssue($property, $staff, $owner, 1);

    $payment = OwnerPayment::query()->sole();
    expect($payment->status)->toBe(OwnerPaymentStatus::Paid)->and($payment->amount)->toBe('116.66')->and($payment->month->toDateString())->toBe('2026-03-01')
        ->and(OwnerStatement::query()->count())->toBe(2);
});

test('payments are validated: status, amount, date, hold note and over-payment', function (array $payload, string $field) {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    stIssue($property, $staff, $owner);

    $this->actingAs($staff)->post(stUrl($property, '/'.$owner->id.'/2026-03/payments'), $payload)->assertSessionHasErrors($field);
    expect(OwnerPayment::query()->count())->toBe(0);
})->with([
    'pending is not recordable' => [['status' => 'pending'], 'status'],
    'unknown status' => [['status' => 'sent'], 'status'],
    'paid without amount' => [['status' => 'paid', 'paid_on' => '2026-04-05'], 'amount'],
    'paid without date' => [['status' => 'paid', 'amount' => '10.00'], 'paid_on'],
    'zero amount' => [['status' => 'paid', 'amount' => '0.00', 'paid_on' => '2026-04-05'], 'amount'],
    'three decimals' => [['status' => 'paid', 'amount' => '1.005', 'paid_on' => '2026-04-05'], 'amount'],
    'exponent' => [['status' => 'paid', 'amount' => '1e99999999', 'paid_on' => '2026-04-05'], 'amount'],
    'bad date' => [['status' => 'paid', 'amount' => '10.00', 'paid_on' => '05/04/2026'], 'paid_on'],
    'on hold without a note' => [['status' => 'on_hold'], 'note'],
    'bad method' => [['status' => 'processing', 'method' => 'crypto'], 'method'],
    'long reference' => [['status' => 'processing', 'reference' => str_repeat('x', 121)], 'reference'],
]);

test('a future payment date, an overpayment and a payment on a statement with nothing due are refused', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    stIssue($property, $staff, $owner);
    $url = stUrl($property, '/'.$owner->id.'/2026-03/payments');

    $this->actingAs($staff)->post($url, ['status' => 'paid', 'amount' => '10.00', 'paid_on' => '2026-10-15']);
    $this->actingAs($staff)->post($url, ['status' => 'paid', 'amount' => '116.67', 'paid_on' => '2026-04-05']);
    expect(OwnerPayment::query()->count())->toBe(0);

    $negative = OwnersTestHelper::owner($property, 'Owes');
    OwnersTestHelper::contract($property, $negative, Room::query()->where('number', 'A-2')->firstOrFail(), '2026-01-01');
    stIssue($property, $staff, $negative);
    $this->actingAs($staff)->post(stUrl($property, '/'.$negative->id.'/2026-03/payments'), ['status' => 'processing']);
    expect(OwnerPayment::query()->count())->toBe(0);
});

test('a paid month changes only by being returned, a repeat entry records nothing, and payments are append only', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    stIssue($property, $staff, $owner);
    $url = stUrl($property, '/'.$owner->id.'/2026-03/payments');
    $paid = ['status' => 'paid', 'amount' => '116.66', 'paid_on' => '2026-04-05'];

    $this->actingAs($staff)->post($url, $paid);
    $this->actingAs($staff)->post($url, $paid);
    $this->actingAs($staff)->post($url, ['status' => 'processing']);
    expect(OwnerPayment::query()->count())->toBe(1);

    $this->actingAs($staff)->post($url, ['status' => 'failed', 'note' => 'Bounced']);
    expect(OwnerPayment::query()->count())->toBe(2)
        ->and(fn () => DB::table('owner_payments')->update(['note' => 'x']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('owner_payments')->delete())->toThrow(QueryException::class);
});

test('a payment snapshots the masked bank and never the full number', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    $this->actingAs($staff)->put('/p/'.$property->code.'/settings/unit-owners/'.$owner->id.'/bank', ['bank_name' => 'Maybank', 'account_name' => 'Aisha', 'account_number' => '5123456789012']);
    stIssue($property, $staff, $owner);

    $this->actingAs($staff)->post(stUrl($property, '/'.$owner->id.'/2026-03/payments'), ['status' => 'paid', 'amount' => '100.00', 'paid_on' => '2026-04-05']);
    $this->actingAs($staff)->put('/p/'.$property->code.'/settings/unit-owners/'.$owner->id.'/bank', ['bank_name' => 'CIMB', 'account_name' => 'Aisha', 'account_number' => '9999999999999']);

    $payment = OwnerPayment::query()->sole();
    expect($payment->bank_snapshot)->toBe(['bank_name' => 'Maybank', 'account_name' => 'Aisha', 'account_number' => '••••9012'])
        ->and(json_encode(Activity::query()->get()->toArray()))->not->toContain('5123456789012')->not->toContain('9999999999999');

    $detail = $this->actingAs($staff)->get(stUrl($property, '/'.$owner->id.'/2026-03'));
    expect($detail->getContent())->not->toContain('5123456789012')->not->toContain('9999999999999')->and($detail->getContent())->toContain('9999');
});

test('a statement cannot be voided while its payment is paid, only after the payment is returned', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    stIssue($property, $staff, $owner);
    $pay = stUrl($property, '/'.$owner->id.'/2026-03/payments');
    $void = stUrl($property, '/'.$owner->id.'/2026-03/void');
    $this->actingAs($staff)->post($pay, ['status' => 'paid', 'amount' => '100.00', 'paid_on' => '2026-04-05']);

    $this->actingAs($staff)->post($void, ['revision' => 1, 'reason' => 'Fix']);
    expect(OwnerStatement::query()->sole()->status->value)->toBe('issued');

    $this->actingAs($staff)->post($pay, ['status' => 'failed', 'note' => 'Returned']);
    $this->actingAs($staff)->post($void, ['revision' => 1, 'reason' => 'Fix']);
    expect(OwnerStatement::query()->sole()->status->value)->toBe('voided')->and(OwnerPayment::query()->count())->toBe(2);
});

test('payments need the manage permission and another property\'s owner answers 404', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = stWorld();
    $foreign = stWorld()['owner'];
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    stIssue($property, $staff, $owner);

    $this->actingAs($frontDesk)->post(stUrl($property, '/'.$owner->id.'/2026-03/payments'), ['status' => 'processing'])->assertForbidden();
    $this->actingAs($staff)->post(stUrl($property, '/'.$foreign->id.'/2026-03/payments'), ['status' => 'processing'])->assertNotFound();
    expect(OwnerPayment::query()->count())->toBe(0);
});
