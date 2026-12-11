<?php

declare(strict_types=1);

use App\Enums\Catalogues\PolicyChargeMode;
use App\Enums\Catalogues\PolicyRateBasis;
use App\Enums\Catalogues\PolicyScope;
use App\Enums\Catalogues\PolicyTab;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Catalogues\Tax;
use App\Models\Platform\Activity;
use App\Services\Catalogues\RoomRevenueTaxIds;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function policyFormPayload(array $overrides = []): array
{
    return [
        'charge_mode' => PolicyChargeMode::Free->value,
        'applies_to' => PolicyScope::FirstNight->value,
        'own_taxes' => false,
        'text_en' => 'Free cancellation.',
        'text_ms' => 'Pembatalan percuma.',
        ...$overrides,
    ];
}

test('all room revenue routes enforce settings permission, property scoping, valid tabs and tax ownership', function () {
    $property = PropertyTestHelper::createProperty();
    $foreign = PropertyTestHelper::createProperty();
    $foreignTax = $foreign->taxes()->firstOrFail();
    $owner = PropertyTestHelper::addStaff($property);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($housekeeping)->get(route('catalogues.room-revenue.index', $property))->assertForbidden();
    $this->actingAs($housekeeping)->put(route('catalogues.room-revenue.update', $property), ['tax_ids' => []])->assertForbidden();
    $this->actingAs($housekeeping)->postJson(route('catalogues.room-revenue.preview', $property), ['tax_ids' => []])->assertForbidden();
    $this->actingAs($housekeeping)->get(route('catalogues.room-revenue.day-use.show', $property))->assertForbidden();
    $this->actingAs($housekeeping)->put(route('catalogues.room-revenue.day-use.update', $property), ['tax_ids' => []])->assertForbidden();
    $this->actingAs($housekeeping)->postJson(route('catalogues.room-revenue.day-use.preview', $property), ['tax_ids' => []])->assertForbidden();
    $this->actingAs($housekeeping)->get(route('catalogues.room-revenue.policies.show', [$property, PolicyTab::NoShow]))->assertForbidden();
    $this->actingAs($housekeeping)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::NoShow]), policyFormPayload())->assertForbidden();
    $this->actingAs($housekeeping)->postJson(route('catalogues.room-revenue.policies.preview', [$property, PolicyTab::NoShow]), policyFormPayload())->assertForbidden();

    $this->actingAs($owner)->get(route('catalogues.room-revenue.index', $foreign))->assertNotFound();
    $this->actingAs($owner)->get(route('catalogues.room-revenue.day-use.show', $foreign))->assertNotFound();
    $this->actingAs($owner)->get(route('catalogues.room-revenue.policies.show', [$foreign, PolicyTab::NoShow]))->assertNotFound();
    $this->actingAs($owner)->get("/p/{$property->code}/settings/room-revenue/unknown-tab")->assertNotFound();

    $this->actingAs($owner)
        ->putJson(route('catalogues.room-revenue.update', $property), ['tax_ids' => [$foreignTax->id]])
        ->assertJsonValidationErrors('tax_ids.0');
    $this->actingAs($owner)
        ->postJson(route('catalogues.room-revenue.preview', $property), ['tax_ids' => [$foreignTax->id]])
        ->assertJsonValidationErrors('tax_ids.0');
    $this->actingAs($owner)
        ->putJson(route('catalogues.room-revenue.day-use.update', $property), ['tax_ids' => [$foreignTax->id]])
        ->assertJsonValidationErrors('tax_ids.0');
    $this->actingAs($owner)
        ->postJson(route('catalogues.room-revenue.day-use.preview', $property), ['tax_ids' => [$foreignTax->id]])
        ->assertJsonValidationErrors('tax_ids.0');
    $this->actingAs($owner)
        ->putJson(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::NoShow]), policyFormPayload([
            'own_taxes' => true,
            'tax_ids' => [$foreignTax->id],
        ]))
        ->assertJsonValidationErrors('tax_ids.0');
});

test('room revenue taxes preview writes nothing and save respects own_taxes and leaves day use untouched', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $sst = $property->taxes()->where('code', 'SST')->firstOrFail();
    $ttx = $property->taxes()->where('code', 'TTX')->firstOrFail();
    $sst->update(['enabled' => true]);
    $ttx->update(['enabled' => true]);

    $this->actingAs($owner)
        ->postJson(route('catalogues.room-revenue.preview', $property), ['tax_ids' => [$sst->id, $ttx->id]])
        ->assertOk()
        ->assertJsonPath('sampleAmount', '100.00')
        ->assertJsonPath('localTotal', '108.00')
        ->assertJsonPath('foreignTotal', '118.00');

    expect(Activity::query()->where('event', 'room_revenue.taxes_updated')->count())->toBe(0);

    // Give No-show its own taxes (none) and give DAY_USE SST only.
    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::NoShow]), policyFormPayload([
        'own_taxes' => true,
        'tax_ids' => [],
    ]))->assertRedirect();
    $this->actingAs($owner)->put(route('catalogues.room-revenue.day-use.update', $property), [
        'tax_ids' => [$sst->id],
    ])->assertRedirect();

    // Update room revenue taxes to TTX only.
    $this->actingAs($owner)->put(route('catalogues.room-revenue.update', $property), [
        'tax_ids' => [$ttx->id],
    ])->assertRedirect(route('catalogues.room-revenue.index', $property));

    $taxIds = app(RoomRevenueTaxIds::class);
    expect($taxIds->forRoom($property))->toBe([$ttx->id])
        ->and($taxIds->linkedTo($property, SystemTransactionCode::NoShowRevenue))->toBe([])
        ->and($taxIds->linkedTo($property, SystemTransactionCode::CancellationRevenue))->toBe([$ttx->id])
        ->and($taxIds->linkedTo($property, SystemTransactionCode::EarlyDepartureRevenue))->toBe([$ttx->id])
        ->and($taxIds->linkedTo($property, SystemTransactionCode::LateCheckoutRevenue))->toBe([$ttx->id])
        ->and($taxIds->linkedTo($property, SystemTransactionCode::DayUseRevenue))->toBe([$sst->id])
        ->and(Activity::query()->where('event', 'room_revenue.taxes_updated')->value('property_id'))->toBe($property->id);

    // Saving the same taxes again writes no second activity log.
    $this->actingAs($owner)->put(route('catalogues.room-revenue.update', $property), [
        'tax_ids' => [$ttx->id],
    ])->assertRedirect();
    expect(Activity::query()->where('event', 'room_revenue.taxes_updated')->count())->toBe(1);
});

test('day use preview writes nothing and save updates only day use taxes', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $sst = $property->taxes()->where('code', 'SST')->firstOrFail();
    $sst->update(['enabled' => true]);

    $this->actingAs($owner)
        ->get(route('catalogues.room-revenue.day-use.show', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('catalogues/room-revenue/day-use'));

    $this->actingAs($owner)
        ->postJson(route('catalogues.room-revenue.day-use.preview', $property), ['tax_ids' => [$sst->id]])
        ->assertOk()
        ->assertJsonPath('localTotal', '108.00')
        ->assertJsonPath('foreignTotal', '108.00');

    $taxIds = app(RoomRevenueTaxIds::class);
    expect($taxIds->linkedTo($property, SystemTransactionCode::DayUseRevenue))->toBe([])
        ->and(Activity::query()->where('event', 'day_use.taxes_updated')->count())->toBe(0);

    $this->actingAs($owner)
        ->put(route('catalogues.room-revenue.day-use.update', $property), ['tax_ids' => [$sst->id]])
        ->assertRedirect(route('catalogues.room-revenue.day-use.show', $property));

    expect($taxIds->linkedTo($property, SystemTransactionCode::DayUseRevenue))->toBe([$sst->id])
        ->and(Activity::query()->where('event', 'day_use.taxes_updated')->value('property_id'))->toBe($property->id);

    // Unchanged save logs nothing.
    $this->actingAs($owner)
        ->put(route('catalogues.room-revenue.day-use.update', $property), ['tax_ids' => [$sst->id]])
        ->assertRedirect();
    expect(Activity::query()->where('event', 'day_use.taxes_updated')->count())->toBe(1);
});

test('saving every policy in every charge mode works including paid cancellation with steps', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    // No-show: FixedAmount -> Percentage -> Free
    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::NoShow]), policyFormPayload([
        'charge_mode' => PolicyChargeMode::FixedAmount->value,
        'amount' => '150.00',
        'applies_to' => PolicyScope::FirstNight->value,
    ]))->assertRedirect();

    $noShow = $property->roomRevenuePolicies()->where('code', SystemTransactionCode::NoShowRevenue->value)->firstOrFail();
    expect($noShow->charge_mode)->toBe(PolicyChargeMode::FixedAmount)
        ->and($noShow->amount)->toBe('150.00')
        ->and($noShow->percent)->toBeNull()
        ->and($noShow->percent_basis)->toBeNull();

    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::NoShow]), policyFormPayload([
        'charge_mode' => PolicyChargeMode::Percentage->value,
        'percent' => '100',
        'percent_basis' => PolicyRateBasis::CurrentRate->value,
        'applies_to' => PolicyScope::WholeStay->value,
    ]))->assertRedirect();

    $noShow->refresh();
    expect($noShow->charge_mode)->toBe(PolicyChargeMode::Percentage)
        ->and($noShow->amount)->toBeNull()
        ->and($noShow->percent)->toBe('100.00')
        ->and($noShow->percent_basis)->toBe(PolicyRateBasis::CurrentRate);

    // Early departure: auto-fills UnusedNights scope
    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::EarlyDeparture]), [
        'charge_mode' => PolicyChargeMode::Percentage->value,
        'percent' => '50.00',
        'percent_basis' => PolicyRateBasis::BookedRate->value,
        'own_taxes' => false,
        'text_en' => 'Half of unused nights.',
        'text_ms' => 'Separuh malam tidak digunakan.',
    ])->assertRedirect();

    $early = $property->roomRevenuePolicies()->where('code', SystemTransactionCode::EarlyDepartureRevenue->value)->firstOrFail();
    expect($early->applies_to)->toBe(PolicyScope::UnusedNights)
        ->and($early->percent)->toBe('50.00');

    // Late check-out: auto-fills OneCharge scope
    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::LateCheckout]), [
        'charge_mode' => PolicyChargeMode::FixedAmount->value,
        'amount' => '80.00',
        'own_taxes' => false,
        'text_en' => 'RM80 late checkout.',
        'text_ms' => 'RM80 daftar keluar lewat.',
    ])->assertRedirect();

    $late = $property->roomRevenuePolicies()->where('code', SystemTransactionCode::LateCheckoutRevenue->value)->firstOrFail();
    expect($late->applies_to)->toBe(PolicyScope::OneCharge)
        ->and($late->amount)->toBe('80.00');

    // Cancellation: paid percentage with steps -> paid fixed amount with steps -> free clears steps
    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::Cancellation]), policyFormPayload([
        'charge_mode' => PolicyChargeMode::Percentage->value,
        'percent_basis' => PolicyRateBasis::BookedRate->value,
        'applies_to' => PolicyScope::WholeStay->value,
        'steps' => [
            ['days_before' => 1, 'percent' => '75'],
            ['days_before' => 30, 'percent' => '30'],
            ['days_before' => 15, 'percent' => '50'],
        ],
    ]))->assertRedirect();

    $cancel = $property->roomRevenuePolicies()->where('code', SystemTransactionCode::CancellationRevenue->value)->with('steps')->firstOrFail();
    expect($cancel->amount)->toBeNull()
        ->and($cancel->percent)->toBeNull()
        ->and($cancel->steps->pluck('days_before')->all())->toBe([30, 15, 1])
        ->and($cancel->steps->pluck('percent')->all())->toBe(['30.00', '50.00', '75.00']);

    $logCount = Activity::query()->where('event', 'room_revenue_policy.updated')->count();
    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::Cancellation]), policyFormPayload([
        'charge_mode' => PolicyChargeMode::Percentage->value,
        'percent_basis' => PolicyRateBasis::BookedRate->value,
        'applies_to' => PolicyScope::WholeStay->value,
        'steps' => [
            ['days_before' => 30, 'percent' => '30.00'],
            ['days_before' => 15, 'percent' => '50.00'],
            ['days_before' => 1, 'percent' => '75.00'],
        ],
    ]))->assertRedirect();
    expect(Activity::query()->where('event', 'room_revenue_policy.updated')->count())->toBe($logCount);

    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::Cancellation]), policyFormPayload([
        'charge_mode' => PolicyChargeMode::FixedAmount->value,
        'applies_to' => PolicyScope::FirstNight->value,
        'steps' => [
            ['days_before' => 7, 'amount' => '0'],
            ['days_before' => 0, 'amount' => '100'],
        ],
    ]))->assertRedirect();

    $cancel->refresh()->load('steps');
    expect($cancel->steps->pluck('amount')->all())->toBe(['0.00', '100.00'])
        ->and($cancel->steps->pluck('percent')->all())->toBe([null, null]);

    $this->actingAs($owner)->put(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::Cancellation]), policyFormPayload([
        'charge_mode' => PolicyChargeMode::Free->value,
        'applies_to' => PolicyScope::FirstNight->value,
    ]))->assertRedirect();

    expect($cancel->steps()->count())->toBe(0);
});

test('policy validation enforces allowed scope, currency decimals, unique step days and preview writes nothing', function () {
    $property = PropertyTestHelper::createProperty();
    $property->settings()->update(['currency' => 'JPY']);
    $owner = PropertyTestHelper::addStaff($property);

    $this->actingAs($owner)
        ->putJson(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::NoShow]), policyFormPayload([
            'charge_mode' => PolicyChargeMode::FixedAmount->value,
            'amount' => '100.5',
            'applies_to' => PolicyScope::UnusedNights->value,
        ]))
        ->assertJsonValidationErrors(['amount', 'applies_to']);

    $this->actingAs($owner)
        ->putJson(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::Cancellation]), policyFormPayload([
            'charge_mode' => PolicyChargeMode::Percentage->value,
            'percent_basis' => PolicyRateBasis::BookedRate->value,
            'applies_to' => PolicyScope::WholeStay->value,
            'steps' => [
                ['days_before' => 7, 'percent' => '50'],
                ['days_before' => 7, 'percent' => '75'],
            ],
        ]))
        ->assertJsonValidationErrors(['steps.0.days_before', 'steps.1.days_before']);

    $this->actingAs($owner)
        ->postJson(route('catalogues.room-revenue.policies.preview', [$property, PolicyTab::Cancellation]), policyFormPayload([
            'charge_mode' => PolicyChargeMode::Percentage->value,
            'percent_basis' => PolicyRateBasis::BookedRate->value,
            'applies_to' => PolicyScope::WholeStay->value,
            'steps' => [
                ['days_before' => 14, 'percent' => '0'],
                ['days_before' => 1, 'percent' => '50'],
            ],
        ]))
        ->assertOk()
        ->assertJsonPath('sampleNight', '100')
        ->assertJsonPath('sampleNights', 3)
        ->assertJsonCount(3, 'lines')
        ->assertJsonPath('lines.0.free', true)
        ->assertJsonPath('lines.1.net', '150')
        ->assertJsonPath('lines.2.net', '150');

    $cancel = $property->roomRevenuePolicies()->where('code', SystemTransactionCode::CancellationRevenue->value)->firstOrFail();
    expect($cancel->charge_mode)->toBe(PolicyChargeMode::Free)
        ->and($cancel->steps()->count())->toBe(0);
});

test('missing policy row or missing transaction code refuses with a clear message instead of 500', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    $property->roomRevenuePolicies()->where('code', SystemTransactionCode::NoShowRevenue->value)->delete();

    $this->actingAs($owner)
        ->getJson(route('catalogues.room-revenue.policies.show', [$property, PolicyTab::NoShow]))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'policy_missing');

    $this->actingAs($owner)
        ->putJson(route('catalogues.room-revenue.policies.update', [$property, PolicyTab::NoShow]), policyFormPayload())
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'policy_missing');

    $property->transactionCodes()->where('system_key', SystemTransactionCode::DayUseRevenue->value)->delete();

    $this->actingAs($owner)
        ->getJson(route('catalogues.room-revenue.day-use.show', $property))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'transaction_code_missing');

    $this->actingAs($owner)
        ->putJson(route('catalogues.room-revenue.day-use.update', $property), ['tax_ids' => []])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'transaction_code_missing');
});

test('room revenue pages keep a constant query count as taxes and steps grow', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);

    $measure = function (string $url) use ($owner): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($owner)->get($url)->assertOk();

        return count(DB::getQueryLog());
    };

    $urls = [
        route('catalogues.room-revenue.index', $property),
        route('catalogues.room-revenue.day-use.show', $property),
        route('catalogues.room-revenue.policies.show', [$property, PolicyTab::Cancellation]),
    ];

    $small = [];
    foreach ($urls as $url) {
        $measure($url);
        $small[$url] = $measure($url);
    }

    foreach (range(1, 15) as $index) {
        Tax::factory()->create([
            'property_id' => $property->id,
            'name' => 'Extra tax '.$index,
            'code' => 'EXT_'.$index,
        ]);
    }

    $cancel = $property->roomRevenuePolicies()->where('code', SystemTransactionCode::CancellationRevenue->value)->firstOrFail();
    $cancel->update([
        'charge_mode' => PolicyChargeMode::Percentage,
        'percent_basis' => PolicyRateBasis::BookedRate,
        'applies_to' => PolicyScope::WholeStay,
    ]);
    foreach (range(1, 10) as $days) {
        $cancel->steps()->create([
            'property_id' => $property->id,
            'days_before' => $days * 3,
            'percent' => '25.00',
        ]);
    }

    foreach ($urls as $url) {
        expect($measure($url))->toBe($small[$url]);
    }
});
