<?php

declare(strict_types=1);

use App\Actions\CityLedger\AllocateArPayment;
use App\Actions\CityLedger\AutoAllocateArPayment;
use App\Actions\CityLedger\RecordArPayment;
use App\Actions\CityLedger\ReverseAllocation;
use App\Actions\CityLedger\VoidArPayment;
use App\Data\CityLedger\NewArPaymentData;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\Companies\CompanyStatus;
use App\Models\BusinessDates\BusinessDate;
use App\Services\CityLedger\AgingReport;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArPaymentBalance;
use App\Services\CityLedger\ArPaymentResult;
use App\Services\CityLedger\StatementBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = CityLedgerTestHelper::owner($this->property);
    CityLedgerTestHelper::openBusinessDate($this->property, '2026-10-14');
    $this->company = CityLedgerTestHelper::company($this->property);
    $this->method = CityLedgerTestHelper::bankMethod($this->property);
});

function pay(object $test, string $amount, ?string $key = null, bool $allocate = false): ArPaymentResult
{
    return app(RecordArPayment::class)($test->owner, $test->company, new NewArPaymentData(
        paymentMethodId: $test->method->id,
        amount: $amount,
        receivedOn: null,
        reference: 'REF-1',
        notes: null,
        idempotencyKey: $key ?? (string) Str::uuid(),
    ), $allocate);
}

test('staff see active allocations and bank transfer methods but reversed amounts leave the allocation list', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '120.00']);
    $payment = pay($this, '80.00')->payment;
    $allocation = app(AllocateArPayment::class)($this->owner, $payment, [$invoice->id => '50.00'])->allocations[0];
    $url = route('finance.city-ledger.companies.payments.index', [$this->property, $this->company]);
    $this->actingAs($this->owner)->get($url)->assertInertia(fn ($page) => $page
        ->where('payments.0.allocations.0.id', $allocation->id)->where('payments.0.allocations.0.invoiceId', $invoice->id)
        ->where('payments.0.unallocated', '30.00')->where('methods', fn ($rows) => collect($rows)->contains('type', 'bank_transfer')));
    app(ReverseAllocation::class)($this->owner, $allocation, 'Incorrect invoice');
    $this->get($url)->assertInertia(fn ($page) => $page->has('payments.0.allocations', 0)->where('payments.0.unallocated', '80.00'));
});

test('oversized receipts return a field error before posting', function (): void {
    $this->actingAs($this->owner)->post(route('finance.city-ledger.companies.payments.store', [
        'property' => $this->property, 'company' => $this->company,
    ]), [
        'payment_method_id' => $this->method->id,
        'amount' => '10000000000.00',
        'reference' => 'TRANSFER',
        'idempotency_key' => (string) Str::uuid(),
    ])->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('ar_payments', 0);
});

test('a payment gets a receipt number and replays once for the same key', function (): void {
    $key = (string) Str::uuid();
    $first = pay($this, '500.00', $key);
    $second = pay($this, '500.00', $key);

    expect($first->isRefused())->toBeFalse()
        ->and($second->replayed)->toBeTrue()
        ->and($second->payment?->id)->toBe($first->payment?->id)
        ->and($first->payment?->receipt_number)->not->toBeNull();
});

test('reusing a key with a different payload is refused', function (): void {
    $key = (string) Str::uuid();
    pay($this, '500.00', $key);
    $changed = pay($this, '600.00', $key);
    expect(pay($this, '500.00', $key, allocate: true)->refusal)->toBe(ArPaymentResult::REFUSAL_IDEMPOTENCY_CONFLICT);

    expect($changed->isRefused())->toBeTrue()
        ->and($changed->refusal)->toBe(ArPaymentResult::REFUSAL_IDEMPOTENCY_CONFLICT);
});

test('allocation is capped by the invoice balance and the unallocated amount', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '300.00']);
    $payment = pay($this, '500.00')->payment;

    $over = app(AllocateArPayment::class)($this->owner, $payment, [$invoice->id => '400.00']);
    expect($over->refusal)->toBe(ArPaymentResult::REFUSAL_EXCEEDS_INVOICE_BALANCE);

    $allocated = app(AllocateArPayment::class)($this->owner, $payment, [$invoice->id => '300.00']);
    expect($allocated->isRefused())->toBeFalse()
        ->and(app(ArInvoiceBalance::class)->forInvoice($invoice->refresh()))->toBe('0.00')
        ->and($invoice->refresh()->status)->toBe(ArInvoiceStatus::Settled)
        ->and(app(ArPaymentBalance::class)->unallocated($payment->refresh()))->toBe('200.00');
});

test('auto allocation fills the oldest invoice first and leaves the rest as credit', function (): void {
    $later = CityLedgerTestHelper::invoice($this->company, ['amount' => '200.00', 'due_on' => '2026-12-01', 'number' => 'INV-2']);
    $sooner = CityLedgerTestHelper::invoice($this->company, ['amount' => '200.00', 'due_on' => '2026-10-20', 'number' => 'INV-1']);
    $payment = pay($this, '300.00')->payment;

    app(AutoAllocateArPayment::class)($this->owner, $payment);

    expect(app(ArInvoiceBalance::class)->forInvoice($sooner->refresh()))->toBe('0.00')
        ->and(app(ArInvoiceBalance::class)->forInvoice($later->refresh()))->toBe('100.00')
        ->and(app(ArPaymentBalance::class)->unallocated($payment->refresh()))->toBe('0.00');
});

test('reversing an allocation reopens the invoice and returns the money as credit', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '300.00']);
    $payment = pay($this, '300.00')->payment;
    $allocated = app(AllocateArPayment::class)($this->owner, $payment, [$invoice->id => '300.00']);
    $allocation = $allocated->allocations[0];

    $reversed = app(ReverseAllocation::class)($this->owner, $allocation, 'Wrong invoice');

    expect($reversed->isRefused())->toBeFalse()
        ->and($invoice->refresh()->status)->toBe(ArInvoiceStatus::Open)
        ->and(app(ArPaymentBalance::class)->unallocated($payment->refresh()))->toBe('300.00');

    expect(app(ReverseAllocation::class)($this->owner, $allocation->refresh(), 'Again')->refusal)
        ->toBe(ArPaymentResult::REFUSAL_ALREADY_REVERSED);
});

test('a payment with allocations cannot be voided', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '300.00']);
    $payment = pay($this, '300.00')->payment;
    app(AllocateArPayment::class)($this->owner, $payment, [$invoice->id => '100.00']);

    expect(app(VoidArPayment::class)($this->owner, $payment)->refusal)
        ->toBe(ArPaymentResult::REFUSAL_PAYMENT_HAS_ALLOCATIONS);
});

test('aging buckets by due date and reconciles to the city ledger balance', function (): void {
    $asAt = CarbonImmutable::parse('2026-12-14');

    foreach ([['2026-12-20', '100.00'], ['2026-12-10', '200.00'], ['2026-11-10', '300.00'], ['2026-10-10', '400.00'], ['2026-09-01', '500.00']] as $index => [$due, $amount]) {
        CityLedgerTestHelper::invoice($this->company, [
            'amount' => $amount,
            'due_on' => $due,
            'number' => 'INV-B'.$index,
        ]);
    }

    CityLedgerTestHelper::payment($this->company, ['amount' => '50.00']);

    $report = app(AgingReport::class)->build($this->property, $asAt);
    $row = collect($report->rows)->firstWhere('companyId', $this->company->id);

    expect($row->current)->toBe('100.00')
        ->and($row->days1to30)->toBe('200.00')
        ->and($row->days31to60)->toBe('300.00')
        ->and($row->days61to90)->toBe('400.00')
        ->and($row->over90)->toBe('500.00')
        ->and($row->credit)->toBe('-50.00')
        ->and($row->total)->toBe('1450.00')
        ->and($report->totals->total)->toBe('1450.00');
});

test('aging and statements retain the balances before later payments and reversals', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '400.00', 'issued_on' => '2026-10-13']);
    $receipt = pay($this, '400.00', allocate: true);
    $statement = fn (string $day) => app(StatementBuilder::class)->build(
        $this->company, CarbonImmutable::parse($day), CarbonImmutable::parse($day),
    );

    expect($statement('2026-10-13')->closingBalance)->toBe('400.00')
        ->and($statement('2026-10-13')->aging->total)->toBe('400.00');

    BusinessDate::query()->where('property_id', $this->property->id)->update(['date' => '2026-10-15']);
    app(ReverseAllocation::class)($this->owner, $receipt->allocations[0], 'Wrong transfer');
    app(VoidArPayment::class)($this->owner, $receipt->payment);

    expect($statement('2026-10-14')->aging->total)->toBe('0.00')
        ->and($statement('2026-10-14')->closingBalance)->toBe('0.00')
        ->and($statement('2026-10-15')->openingBalance)->toBe('0.00')
        ->and($statement('2026-10-15')->closingBalance)->toBe('400.00')
        ->and($statement('2026-10-15')->aging->total)->toBe('400.00')
        ->and($invoice->refresh()->status)->toBe(ArInvoiceStatus::Open);
});

test('allocation, reversal and void refuse a closed business date', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '400.00']);
    $receipt = pay($this, '100.00', allocate: true);
    $other = pay($this, '50.00')->payment;
    BusinessDate::query()->where('property_id', $this->property->id)->delete();

    expect(app(AllocateArPayment::class)($this->owner, $other, [$invoice->id => '50.00'])->refusal)->toBe('no_business_date')
        ->and(app(ReverseAllocation::class)($this->owner, $receipt->allocations[0], 'Wrong transfer')->refusal)->toBe('no_business_date')
        ->and(app(VoidArPayment::class)($this->owner, $other)->refusal)->toBe('no_business_date')
        ->and(app(ArInvoiceBalance::class)->forInvoice($invoice))->toBe('300.00');
});

test('the statement shows the opening balance, activity and a closing balance', function (): void {
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '1000.00', 'issued_on' => '2026-10-14', 'due_on' => '2026-11-13']);
    CityLedgerTestHelper::payment($this->company, ['amount' => '400.00', 'received_on' => '2026-10-20']);

    $statement = app(StatementBuilder::class)->build(
        $this->company,
        CarbonImmutable::parse('2026-10-01'),
        CarbonImmutable::parse('2026-10-31'),
    );

    expect($statement->openingBalance)->toBe('0.00')
        ->and($statement->closingBalance)->toBe('600.00')
        ->and($statement->lines)->toHaveCount(2)
        ->and($statement->lines[0]->number)->toBe($invoice->number);
});

test('a suspended company can still pay what it owes', function (): void {
    $this->company->update(['status' => CompanyStatus::Suspended]);

    expect(pay($this, '100.00')->isRefused())->toBeFalse();
});

test('a receipt is refused without an open business date', function (): void {
    BusinessDate::query()->where('property_id', $this->property->id)->delete();

    expect(pay($this, '100.00')->refusal)->toBe(ArPaymentResult::REFUSAL_NO_BUSINESS_DATE);
});

test('a receipt of another company of the same property answers 404 under this company', function (): void {
    $other = CityLedgerTestHelper::company($this->property, ['name' => 'Other Co']);
    $theirs = CityLedgerTestHelper::payment($other, ['amount' => '100.00']);
    $params = ['property' => $this->property->code, 'company' => $this->company->id, 'payment' => $theirs->id];

    $this->actingAs($this->owner)->get(route('finance.city-ledger.companies.payments.receipt', $params))->assertNotFound();
    $this->post(route('finance.city-ledger.companies.payments.void', $params))->assertNotFound();
});

test('the aging page runs the same queries for one company and for many', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get(route('finance.city-ledger.aging', ['property' => $this->property->code]))->assertOk();

        return count(DB::getQueryLog());
    };
    CityLedgerTestHelper::invoice($this->company, ['amount' => '100.00', 'number' => 'INV-Q0']);
    $count();
    $one = $count();

    foreach (range(1, 4) as $index) {
        $company = CityLedgerTestHelper::company($this->property, ['name' => 'Co '.$index]);
        CityLedgerTestHelper::invoice($company, ['amount' => '100.00', 'number' => 'INV-Q'.$index]);
    }

    expect($count())->toBe($one);
});
