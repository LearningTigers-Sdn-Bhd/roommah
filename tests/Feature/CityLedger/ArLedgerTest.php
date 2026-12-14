<?php

declare(strict_types=1);

use App\Actions\CityLedger\AllocateArPayment;
use App\Actions\CityLedger\IssueCreditNote;
use App\Actions\CityLedger\ReverseAllocation;
use App\Actions\CityLedger\VoidArInvoice;
use App\Models\BusinessDates\BusinessDate;
use App\Services\CityLedger\ArInvoiceDetail;
use App\Services\CityLedger\StatementBuilder;
use App\Services\Portal\PortalStatements;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = CityLedgerTestHelper::owner($this->property);
    CityLedgerTestHelper::openBusinessDate($this->property);
    $this->company = CityLedgerTestHelper::company($this->property);
    $this->invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '400.00']);
});

test('the database protects every original AR entry and its reversal', function (string $table): void {
    $payment = CityLedgerTestHelper::payment($this->company, ['amount' => '400.00']);
    $allocation = app(AllocateArPayment::class)($this->owner, $payment, [$this->invoice->id => '400.00'])->allocations[0];
    app(ReverseAllocation::class)($this->owner, $allocation, 'Wrong invoice');
    $entry = DB::table($table)->where('property_id', $this->property->id);

    expect($entry->count())->toBe(1);
    expect(fn () => DB::transaction(fn () => $entry->update(['property_id' => $this->property->id])))
        ->toThrow(QueryException::class, 'AR entries are immutable');
    expect(fn () => DB::transaction(fn () => $entry->delete()))
        ->toThrow(QueryException::class, 'AR entries are immutable');
})->with(['ar_invoices', 'ar_payments', 'ar_allocations', 'ar_reversals']);

test('voiding a credit note and invoice preserves historical aging and the portal summary', function (): void {
    $note = app(IssueCreditNote::class)($this->owner, $this->invoice, '100.00', 'Discount')->invoice;
    $first = CarbonImmutable::parse('2026-10-14');
    $next = $first->addDay();
    BusinessDate::query()->where('property_id', $this->property->id)->update(['date' => $next->toDateString()]);
    expect(app(VoidArInvoice::class)($this->owner, $note)->isRefused())->toBeFalse()
        ->and(app(VoidArInvoice::class)($this->owner, $this->invoice)->isRefused())->toBeFalse();

    $statement = app(StatementBuilder::class)->build($this->company, $next, $next);
    $detail = app(ArInvoiceDetail::class)->build($this->invoice->refresh(), $next);
    expect($detail->amount)->toBe('400.00')
        ->and($detail->balance)->toBe('0.00')
        ->and($statement->openingBalance)->toBe('300.00')
        ->and($statement->closingBalance)->toBe('0.00')
        ->and($statement->aging->total)->toBe('0.00')
        ->and(app(StatementBuilder::class)->build($this->company, $first, $first)->aging->total)->toBe('300.00')
        ->and(app(PortalStatements::class)->summary($this->company, $first)['balance'])->toBe('300.00');
});

test('a closed date refuses an invoice void', function (): void {
    BusinessDate::query()->where('property_id', $this->property->id)->update(['status' => 'closed']);
    expect(app(VoidArInvoice::class)($this->owner, $this->invoice)->refusal)->toBe('no_business_date');
    $this->assertDatabaseCount('ar_reversals', 0);
});
