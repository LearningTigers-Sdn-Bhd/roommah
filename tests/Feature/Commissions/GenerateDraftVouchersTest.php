<?php

declare(strict_types=1);

use App\Actions\Commissions\GenerateDraftVouchers;
use App\Actions\Commissions\PostCommissionEntry;
use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\PayoutVoucherStatus;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Tests\Support\BookingEngine\BookingFixture;

it('only carries small MYR debits and stops after two cycles', function (string $currency, string $amount, array $statuses): void {
    $property = BookingFixture::make()['property'];
    $property->settings()->update(['currency' => $currency]);
    $post = app(PostCommissionEntry::class);
    $generate = app(GenerateDraftVouchers::class);
    $post($property, new CommissionEntryInputData(CommissionEntryType::Adjustment, Money::of($amount, $currency), reason: 'Settlement correction'));

    foreach ($statuses as $index => $status) {
        $day = CarbonImmutable::parse('2026-12-16')->addMonthsNoOverflow($index);
        $voucher = $generate($property, $day);
        expect($voucher?->status)->toBe($status)->and($voucher?->amount)->toBe($amount);
        expect($generate($property, $day))->toBeNull();
    }
})->with([
    ['MYR', '-49.99', [PayoutVoucherStatus::CarriedForward, PayoutVoucherStatus::CarriedForward, PayoutVoucherStatus::Draft]],
    ['MYR', '-50.00', [PayoutVoucherStatus::Draft]],
    ['SGD', '-49.99', [PayoutVoucherStatus::Draft]],
]);
