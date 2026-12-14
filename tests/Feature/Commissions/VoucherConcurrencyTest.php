<?php

declare(strict_types=1);

use App\Actions\Commissions\ApprovePayoutVoucher;
use App\Enums\Commissions\PayoutVoucherStatus;
use App\Models\Commissions\PayoutVoucher;
use App\Models\Property\Property;
use App\Models\User;
use Tests\Support\AuditRace;
use Tests\Support\PropertyTestHelper;

it('approves a draft voucher once when two requests race on separate connections', function (): void {
    AuditRace::isolated(function (): void {
        $property = PropertyTestHelper::createProperty(live: true);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $voucher = PayoutVoucher::query()->create([
            'property_id' => $property->id, 'number' => 'PV-202611-RACE', 'period_start' => '2026-10-16',
            'period_end' => '2026-11-15', 'due_on' => '2026-12-01', 'amount' => '-20.00', 'status' => PayoutVoucherStatus::Draft,
        ]);
        $propertyId = $property->id;
        $voucherId = $voucher->id;
        $actors = [$first->id, $second->id];

        $results = AuditRace::run(static function (int $index) use ($propertyId, $voucherId, $actors): string {
            $actor = User::query()->findOrFail($actors[$index]);

            return (string) app(ApprovePayoutVoucher::class)($actor, Property::query()->findOrFail($propertyId), $voucherId)->approved_by;
        });

        expect(array_unique($results))->toHaveCount(1)
            ->and(in_array($results[0], [(string) $first->id, (string) $second->id], true))->toBeTrue();
        $stored = PayoutVoucher::query()->findOrFail($voucherId);
        expect($stored->status)->toBe(PayoutVoucherStatus::Approved)
            ->and((string) $stored->approved_by)->toBe($results[0]);
    });
});
