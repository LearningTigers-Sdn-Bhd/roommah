<?php

declare(strict_types=1);

use App\Actions\Commissions\AddVoucherAdjustment;
use App\Actions\Commissions\ApprovePayoutVoucher;
use App\Actions\Commissions\GenerateDraftVouchers;
use App\Actions\Commissions\MarkPayoutVoucherPaid;
use App\Actions\Commissions\PostCommissionEntry;
use App\Data\Commissions\CommissionEntryInputData;
use App\Enums\Commissions\CommissionEntryType;
use App\Enums\Commissions\PayoutVoucherStatus;
use App\Models\User;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Tests\Support\BookingEngine\BookingFixture;

it('applies a repeated draft adjustment once and preserves the first approval and bank transfer', function (): void {
    $property = BookingFixture::make()['property'];
    $admin = User::factory()->create();
    $secondAdmin = User::factory()->create();
    $day = CarbonImmutable::parse('2026-12-16');
    app(PostCommissionEntry::class)($property, new CommissionEntryInputData(CommissionEntryType::Adjustment, Money::of('-60.00', 'MYR'), reason: 'Opening charge'));
    $voucher = app(GenerateDraftVouchers::class)($property, $day);
    $add = app(AddVoucherAdjustment::class);
    $adjustment = Money::of('-2.50', 'MYR');

    expect($add($admin, $property, $voucher->id, $adjustment, 'Bank charge', 'transfer-one')->amount)->toBe('-62.50')
        ->and($add($admin, $property, $voucher->id, $adjustment, 'Bank charge', 'transfer-one')->amount)->toBe('-62.50');

    $approve = app(ApprovePayoutVoucher::class);
    expect($approve($admin, $property, $voucher->id)->status)->toBe(PayoutVoucherStatus::Approved)
        ->and($approve($secondAdmin, $property, $voucher->id)->approved_by)->toBe($admin->id);

    $pay = app(MarkPayoutVoucherPaid::class);
    expect($pay($admin, $property, $voucher->id, $day, 'FIRST')->status)->toBe(PayoutVoucherStatus::Paid)
        ->and($pay($secondAdmin, $property, $voucher->id, $day, 'SECOND')->paid_reference)->toBe('FIRST');
});
