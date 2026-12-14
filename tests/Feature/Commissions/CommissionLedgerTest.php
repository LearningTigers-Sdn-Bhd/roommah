<?php

declare(strict_types=1);

use App\Actions\Commissions\PostCommissionEntry;
use App\Actions\Commissions\ReverseCommissionEntry;
use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\Commissions\CommissionEntryType;
use App\Exceptions\ActionRefused;
use App\Models\Commissions\CommissionEntry;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Tests\Support\BookingEngine\BookingFixture;

it('posts and reverses idempotently on the property business date', function (): void {
    $property = BookingFixture::make()['property'];
    $post = app(PostCommissionEntry::class);
    $reverse = app(ReverseCommissionEntry::class);
    $input = new CommissionEntryInputData(CommissionEntryType::Adjustment, Money::of('12.34', 'MYR'), idempotencyKey: 'adjustment:1', reason: 'Settlement correction');

    $entry = $post($property, $input);
    expect($post($property, $input)->id)->toBe($entry->id)
        ->and($entry->fresh()->business_date->toDateString())->toBe($property->businessDates()->current()->sole()->date->toDateString());

    $reversal = $reverse($property, $entry->id);
    expect($reversal?->amount)->toBe('-12.34')
        ->and($reverse($property, $entry->id)?->id)->toBe($reversal?->id)
        ->and($reverse($property, $reversal->id))->toBeNull();

    $ledger = CommissionEntry::query()->where('property_id', $property->id);
    expect($ledger->count())->toBe(2)
        ->and(BigDecimal::of((string) $ledger->sum('amount'))->isZero())->toBeTrue();
});

it('refuses to post when the property business date is closed', function (): void {
    $property = BookingFixture::make()['property'];
    $property->businessDates()->current()->update(['status' => 'closed']);
    $input = new CommissionEntryInputData(CommissionEntryType::Adjustment, Money::of('12.34', 'MYR'), reason: 'Settlement correction');

    expect(fn () => app(PostCommissionEntry::class)($property, $input))->toThrow(ActionRefused::class)
        ->and(CommissionEntry::query()->where('property_id', $property->id)->exists())->toBeFalse();
});
