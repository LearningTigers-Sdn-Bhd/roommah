<?php

declare(strict_types=1);

use App\Actions\Catalogues\UpdateChargeItem;
use App\Enums\Catalogues\TransactionCategory;
use App\Models\Catalogues\ChargeItem;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

function historyPayload(ChargeItem $item, string $code): array
{
    return [
        'name' => $item->name,
        'code' => $code,
        'category' => TransactionCategory::Other->value,
        'description' => null,
        'default_amount' => null,
        'charging_unit' => 'per_item',
        'allow_override' => true,
        'auto_add' => false,
        'auto_add_channels' => false,
        'housekeeping_item' => false,
        'active' => true,
    ];
}

test('the first code change records the original, and same-day changes replace one row', function () {
    $property = PropertyTestHelper::createProperty();
    $actor = User::factory()->create();
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $code = $item->transactionCode()->firstOrFail();
    DB::table('transaction_codes')->where('id', $code->id)->update(['created_at' => now()->subDay()]);
    $code->refresh();

    app(UpdateChargeItem::class)($actor, $item, historyPayload($item, 'FIRST_CHANGE'));
    $versions = $code->versions()->orderBy('effective_from')->get();
    $original = $code->code;
    expect($versions)->toHaveCount(2)
        ->and($versions[0]->code)->toBe($original)
        ->and($versions[0]->changed_by_id)->toBeNull();

    app(UpdateChargeItem::class)($actor, $item, historyPayload($item->refresh(), 'SECOND_CHANGE'));
    $versions = $code->versions()->orderBy('effective_from')->get();
    expect($versions)->toHaveCount(2)
        ->and($versions[0]->code)->toBe($original)
        ->and($versions[1]->code)->toBe('SECOND_CHANGE')
        ->and($versions[1]->changed_by_id)->toBe($actor->id);

    $logCount = Activity::query()->where('event', 'charge_item.updated')->count();
    app(UpdateChargeItem::class)($actor, $item->refresh(), historyPayload($item, 'SECOND_CHANGE'));
    expect($code->versions()->count())->toBe(2)
        ->and(Activity::query()->where('event', 'charge_item.updated')->count())->toBe($logCount);
});

test('a code change before go-live is dated by the property date', function () {
    $property = PropertyTestHelper::createProperty();
    $actor = User::factory()->create();
    $item = ChargeItem::factory()->create(['property_id' => $property->id]);
    $code = $item->transactionCode()->firstOrFail();

    app(UpdateChargeItem::class)($actor, $item, historyPayload($item, 'BEFORE_LIVE'));

    expect($code->versions()->value('effective_from')->toDateString())->toBe(
        app(PropertyToday::class)->date($property)->toDateString(),
    );
});
