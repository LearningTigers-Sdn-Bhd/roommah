<?php

declare(strict_types=1);

use App\Data\Owners\StatementContentData;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\PropertyCost;
use App\Services\Owners\OwnerStatementPdf;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\OwnersTestHelper;
use Tests\Support\PropertyTestHelper;

function pdfWorld(): array
{
    $world = OwnersTestHelper::world(2);
    OwnersTestHelper::openDate($world['property'], '2026-04-10');
    $owner = OwnersTestHelper::owner($world['property'], 'Aisha <b>Rahman</b>');
    OwnersTestHelper::contract($world['property'], $owner, $world['rooms'][0], '2026-01-01');
    OwnersTestHelper::night($world['property'], $world['rooms'][0], '2026-03-02', '2026-03-04', '100.00');

    return [...$world, 'owner' => $owner];
}

test('the PDF is made from the frozen snapshot with no operator amount, and escapes owner text', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = pdfWorld();
    test()->actingAs($staff)->post('/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/2026-03/issue', ['revision' => 0]);
    $statement = OwnerStatement::query()->sole();

    $view = view('pdf.owner-statement', [
        'statement' => StatementContentData::fromSnapshot($statement->snapshot),
        'propertyCode' => 'X', 'revision' => 1, 'status' => 'issued', 'issuedOn' => '1 Apr 2026',
    ])->render();

    expect($view)->toContain('Aisha &lt;b&gt;Rahman&lt;/b&gt;')->not->toContain('<b>Rahman</b>')->not->toContain('Operator')->not->toContain('{!!');
    expect(app(OwnerStatementPdf::class)->render($statement))->toStartWith('%PDF');
});

test('the PDF route downloads the latest issued revision, an older revision by number, and 404s otherwise', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = pdfWorld();
    $base = '/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/2026-03';

    $this->actingAs($staff)->get($base.'/pdf')->assertNotFound();
    $this->actingAs($staff)->post($base.'/issue', ['revision' => 0]);
    $this->actingAs($staff)->get($base.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

    OwnersTestHelper::night($property, $rooms[0], '2026-03-10', '2026-03-11');
    $this->actingAs($staff)->post($base.'/issue', ['revision' => 1]);
    $this->actingAs($staff)->get($base.'/pdf?revision=1')->assertOk();

    foreach (['?revision=9', '?revision=abc', '?revision=0'] as $query) {
        $this->actingAs($staff)->get($base.'/pdf'.$query)->assertNotFound();
    }
    $this->actingAs($staff)->get('/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/2026-13/pdf')->assertNotFound();
});

test('a voided statement has no current PDF but its marked copy stays reachable by revision', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = pdfWorld();
    $base = '/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/2026-03';
    $this->actingAs($staff)->post($base.'/issue', ['revision' => 0]);
    $this->actingAs($staff)->post($base.'/void', ['revision' => 1, 'reason' => 'Wrong']);

    $this->actingAs($staff)->get($base.'/pdf')->assertNotFound();
    $this->actingAs($staff)->get($base.'/pdf?revision=1')->assertOk();
});

test('PDF access needs view permission, and another property or owner answers 404', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = pdfWorld();
    $foreign = pdfWorld();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $this->actingAs($staff)->post('/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/2026-03/issue', ['revision' => 0]);

    $this->actingAs($frontDesk)->get('/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/2026-03/pdf')->assertForbidden();
    $this->actingAs($staff)->get('/p/'.$property->code.'/finance/owner-statements/'.$foreign['owner']->id.'/2026-03/pdf')->assertNotFound();
});

test('the forecast lists the current month and the next eleven from bookings and recorded costs', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = pdfWorld();
    OwnersTestHelper::night($property, $rooms[0], '2026-04-20', '2026-04-22', '100.00');
    OwnersTestHelper::night($property, $rooms[0], '2027-03-20', '2027-03-21', '100.00');
    PropertyCost::factory()->for($property)->create(['amount' => '60.00', 'starts_on' => '2026-05-01']);
    PropertyCost::factory()->for($property)->monthly('2026-04-01')->create(['amount' => '20.00']);

    $months = $this->actingAs($staff)->get('/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/forecast')
        ->viewData('page')['props']['months'];

    expect($months)->toHaveCount(12)->and($months[0]['month'])->toBe('2026-04')->and($months[0]['current'])->toBeTrue()->and($months[11]['month'])->toBe('2027-03')
        ->and($months[0]['revenue'])->toBe('200.00')->and($months[0]['costs'])->toBe('10.00')
        ->and($months[1]['costs'])->toBe('40.00')
        ->and($months[2]['costs'])->toBe('10.00')
        ->and($months[11]['revenue'])->toBe('100.00')
        ->and(OwnerStatement::query()->count())->toBe(0);
});

test('the forecast follows ended ownerships and shows nothing after the last night owned', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner] = pdfWorld();
    $owner->contracts()->update(['ends_on' => '2026-06-30']);

    $months = $this->actingAs($staff)->get('/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/forecast')->viewData('page')['props']['months'];

    expect($months[2]['ownerAmount'])->toBe('0.00')->and($months[3]['revenue'])->toBe('0.00')->and($months[3]['nights'])->toBe(0);
});

test('the forecast never counts another owner\'s rooms or nights', function () {
    ['property' => $property, 'staff' => $staff, 'owner' => $owner, 'rooms' => $rooms] = pdfWorld();
    OwnersTestHelper::contract($property, OwnersTestHelper::owner($property, 'Other'), $rooms[1]);
    OwnersTestHelper::night($property, $rooms[1], '2026-04-20', '2026-04-25', '999.00');

    $months = $this->actingAs($staff)->get('/p/'.$property->code.'/finance/owner-statements/'.$owner->id.'/forecast')->viewData('page')['props']['months'];

    expect($months[0]['revenue'])->toBe('0.00');
});

test('the statement list reads the same number of queries for many owners as for a few', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world(6);
    OwnersTestHelper::openDate($property, '2026-04-10');
    PropertyCost::factory()->for($property)->byNights()->create(['amount' => '100.00']);
    $url = '/p/'.$property->code.'/finance/owner-statements?month=2026-03';
    $add = function (int $index) use ($property, $rooms): void {
        $owner = OwnersTestHelper::owner($property, 'Owner '.$index);
        OwnersTestHelper::contract($property, $owner, $rooms[$index], '2026-01-01');
        OwnersTestHelper::night($property, $rooms[$index], '2026-03-02', '2026-03-04');
    };
    $add(0);
    $this->actingAs($staff)->get($url);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($staff)->get($url);
    $few = count(DB::getQueryLog());

    foreach ([1, 2, 3, 4, 5] as $index) {
        $add($index);
    }
    DB::flushQueryLog();
    $this->actingAs($staff)->get($url)->assertInertia(fn (Assert $page) => $page->has('page.rows', 6));

    expect(count(DB::getQueryLog()))->toBe($few);
});
