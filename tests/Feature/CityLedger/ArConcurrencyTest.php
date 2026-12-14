<?php

declare(strict_types=1);

use App\Actions\CityLedger\AllocateArPayment;
use App\Actions\CityLedger\RecordArPayment;
use App\Actions\CityLedger\SettleToCityLedger;
use App\Data\CityLedger\NewArPaymentData;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArPaymentBalance;
use Tests\Support\AuditRace;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

test('concurrent settlement issues only one invoice and one direct bill line', function (): void {
    AuditRace::isolated(function (): void {
        $setup = FrontDeskTestHelper::setupProperty();
        $property = $setup['property'];
        $ownerId = CityLedgerTestHelper::owner($property)->id;
        $company = CityLedgerTestHelper::company($property, ['direct_bill_enabled' => true]);
        $stay = FrontDeskTestHelper::createOvernightUnit(
            $property, $setup['roomType'], $setup['ratePlan'], $setup['source'], '2026-06-10', '2026-06-12', $setup['room101'],
        );
        $folioId = CityLedgerTestHelper::companyFolio($property, $stay['reservation'], $company, '500.00')->id;

        $results = AuditRace::run(static function (int $index) use ($ownerId, $folioId): string {
            $result = app(SettleToCityLedger::class)(User::query()->findOrFail($ownerId), Folio::query()->findOrFail($folioId));

            return $result->refusal ?? 'settled';
        }, atTransaction: true);

        expect($results)->toEqualCanonicalizing(['settled', 'folio_not_open'])
            ->and(ArInvoice::query()->where('folio_id', $folioId)->count())->toBe(1)
            ->and(FolioLine::query()->where('folio_id', $folioId)->where('idempotency_key', 'like', 'city-ledger:%')->count())->toBe(1);
    });
})->group('concurrency');

test('two allocations of one receipt cannot both pass the invoice balance', function (): void {
    AuditRace::isolated(function (): void {
        $property = PropertyTestHelper::createProperty(live: true);
        $owner = CityLedgerTestHelper::owner($property);
        CityLedgerTestHelper::openBusinessDate($property, '2026-10-14');
        $company = CityLedgerTestHelper::company($property);
        $invoice = CityLedgerTestHelper::invoice($company, ['amount' => '300.00']);
        $payment = CityLedgerTestHelper::payment($company, ['amount' => '300.00']);

        $ownerId = $owner->id;
        $paymentId = $payment->id;
        $invoiceId = $invoice->id;

        [$first, $second] = AuditRace::run(static function (int $index) use ($ownerId, $paymentId, $invoiceId): string {
            $result = app(AllocateArPayment::class)(
                User::query()->findOrFail($ownerId),
                ArPayment::query()->findOrFail($paymentId),
                [$invoiceId => '300.00'],
            );

            return $result->isRefused() ? 'refused:'.$result->refusal : 'allocated';
        }, atTransaction: true);

        expect([$first, $second])->toEqualCanonicalizing(['allocated', 'refused:exceeds_invoice_balance'])
            ->and(app(ArInvoiceBalance::class)->forInvoice(ArInvoice::query()->findOrFail($invoiceId)))->toBe('0.00')
            ->and(app(ArPaymentBalance::class)->unallocated(ArPayment::query()->findOrFail($paymentId)))->toBe('0.00');
    });
})->group('concurrency');

test('the same receipt key records one payment under two simultaneous requests', function (): void {
    AuditRace::isolated(function (): void {
        $property = PropertyTestHelper::createProperty(live: true);
        $owner = CityLedgerTestHelper::owner($property);
        CityLedgerTestHelper::openBusinessDate($property, '2026-10-14');
        $company = CityLedgerTestHelper::company($property);
        $method = CityLedgerTestHelper::bankMethod($property);

        $ownerId = $owner->id;
        $companyId = $company->id;
        $methodId = $method->id;

        [$first, $second] = AuditRace::run(static function (int $index) use ($ownerId, $companyId, $methodId): string {
            $result = app(RecordArPayment::class)(
                User::query()->findOrFail($ownerId),
                Company::query()->findOrFail($companyId),
                new NewArPaymentData($methodId, '250.00', null, 'MBB-SAME', null, 'shared-key-1'),
            );

            return $result->isRefused() ? 'refused:'.$result->refusal : 'recorded';
        }, atTransaction: true);

        expect($first)->toBe('recorded')
            ->and($second)->toBe('recorded')
            ->and(ArPayment::query()->count())->toBe(1);
    });
})->group('concurrency');
