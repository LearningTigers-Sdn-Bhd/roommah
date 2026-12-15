<?php

declare(strict_types=1);

use App\Actions\CityLedger\AcceptPaymentProof;
use App\Actions\CityLedger\RejectPaymentProof;
use App\Enums\CityLedger\PaymentProofStatus;
use App\Models\Catalogues\PaymentMethod;
use App\Models\CityLedger\ArPayment;
use App\Models\CityLedger\PaymentProof;
use App\Models\Reservations\Reservation;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\PaymentProofResult;
use App\Services\Folio\FolioBalance;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PortalTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    Storage::fake('local');
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = CityLedgerTestHelper::owner($this->property);
    CityLedgerTestHelper::openBusinessDate($this->property, '2026-10-14');
    $this->company = CityLedgerTestHelper::company($this->property);
    $this->user = PortalTestHelper::companyUser($this->property, $this->company);
});

function slip(object $test, ?string $amount = '300.00'): PaymentProof
{
    $test->actingAs($test->user)->post(route('portal.payment-proofs.store', ['property' => $test->property]), [
        'amount' => $amount,
        'reference' => 'MBB-123',
        'file' => UploadedFile::fake()->createWithContent('slip.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF"),
    ])->assertSessionHasNoErrors();

    return PaymentProof::query()->latest('id')->firstOrFail();
}

test('a slip is uploaded privately and is not money', function (): void {
    $proof = slip($this);

    expect($proof->property_id)->toBe($this->property->id)
        ->and($proof->company_id)->toBe($this->company->id)
        ->and($proof->status)->toBe(PaymentProofStatus::Submitted)
        ->and(ArPayment::query()->count())->toBe(0);

    $this->actingAs($this->owner)->get(route('finance.city-ledger.companies.payments.index', [$this->property, $this->company]))
        ->assertInertia(fn ($page) => $page->where('slips.0.id', $proof->id)->has('slips.0.reservation_id')
            ->has('slips.0.invoice_id')->missing('slips.0.media'));
    $media = $proof->getFirstMedia(PaymentProof::FILE);
    expect($media)->not->toBeNull()
        ->and($media->disk)->toBe('local');
});

test('a spoofed file is refused by content', function (): void {
    $this->actingAs($this->user)->post(route('portal.payment-proofs.store', ['property' => $this->property]), [
        'amount' => '300.00',
        'file' => UploadedFile::fake()->createWithContent('slip.php', '<?php echo 1;'),
    ])->assertSessionHasErrors('file');

    expect(PaymentProof::query()->count())->toBe(0);
});

test('accepting a slip records one payment and a second review records nothing', function (): void {
    $proof = slip($this);

    $first = app(AcceptPaymentProof::class)($this->owner, $proof);

    expect($first->isRefused())->toBeFalse();
    expect($proof->refresh()->status)->toBe(PaymentProofStatus::Accepted);

    $payment = ArPayment::query()->sole();
    expect($payment->ar_payment_id ?? null)->toBeNull()
        ->and((string) $payment->amount)->toBe('300.00');

    $second = app(AcceptPaymentProof::class)($this->owner, $proof->refresh());

    expect($second->refusal)->toBe(PaymentProofResult::REFUSAL_ALREADY_REVIEWED)
        ->and(ArPayment::query()->count())->toBe(1);
});

test('a slip for an invoice fills that invoice first', function (): void {
    $older = CityLedgerTestHelper::invoice($this->company, ['amount' => '500.00', 'due_on' => '2026-10-15']);
    $invoice = CityLedgerTestHelper::invoice($this->company, ['amount' => '500.00']);
    $this->actingAs($this->user)->post(route('portal.payment-proofs.store', ['property' => $this->property]), [
        'amount' => '200.00',
        'reference' => 'MBB-200',
        'ar_invoice_id' => $invoice->id,
        'file' => UploadedFile::fake()->createWithContent('slip.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF"),
    ])->assertSessionHasNoErrors();

    $proof = PaymentProof::query()->latest('id')->firstOrFail();
    app(AcceptPaymentProof::class)($this->owner, $proof);

    expect(app(ArInvoiceBalance::class)->forInvoice($invoice->refresh()))->toBe('300.00')
        ->and(app(ArInvoiceBalance::class)->forInvoice($older))->toBe('500.00');
});

test('a rejection needs a reason and records nothing', function (): void {
    $proof = slip($this);

    expect(fn () => app(RejectPaymentProof::class)($this->owner, $proof, '   '))
        ->toThrow(InvalidArgumentException::class);

    expect(app(RejectPaymentProof::class)($this->owner, $proof, 'Wrong bank account'))->toBeTrue();

    expect($proof->refresh()->status)->toBe(PaymentProofStatus::Rejected)
        ->and($proof->reject_reason)->toBe('Wrong bank account')
        ->and(ArPayment::query()->count())->toBe(0);
});

test('another company cannot open this slip file', function (): void {
    $proof = slip($this);
    $other = CityLedgerTestHelper::company($this->property, ['name' => 'Other Co']);
    $otherUser = PortalTestHelper::companyUser($this->property, $other);

    $this->actingAs($otherUser)
        ->get(route('portal.payment-proofs.file', ['property' => $this->property, 'proof' => $proof->id]))
        ->assertNotFound();

    $this->actingAs($this->user)
        ->get(route('portal.payment-proofs.file', ['property' => $this->property, 'proof' => $proof->id]))
        ->assertOk();
});

test('a proof on an open company folio records a folio payment once', function (): void {
    $setup = FrontDeskTestHelper::setupProperty();
    $setupCompany = CityLedgerTestHelper::company($setup['property'], ['name' => 'Setup Co']);
    $setupOwner = CityLedgerTestHelper::owner($setup['property']);
    $unit = FrontDeskTestHelper::createOvernightUnit(
        $setup['property'],
        $setup['roomType'],
        $setup['ratePlan'],
        $setup['source'],
        '2026-06-10',
        '2026-06-12',
        $setup['room101'],
    );
    $folio = CityLedgerTestHelper::companyFolio($setup['property'], $unit['reservation'], $setupCompany, '400.00');
    $proof = new PaymentProof([
        'reservation_id' => $unit['reservation']->id,
        'company_id' => $setupCompany->id,
        'uploaded_by' => $this->user->id,
        'amount' => '400.00',
        'reference' => 'MBB-400',
        'status' => PaymentProofStatus::Submitted,
    ]);
    $proof->property_id = $setup['property']->id;
    $proof->save();

    $result = app(AcceptPaymentProof::class)($setupOwner, $proof);

    expect($result->isRefused())->toBeFalse()
        ->and($proof->refresh()->payment_id)->not->toBeNull()
        ->and(app(FolioBalance::class)->forFolio($folio->refresh()))->toBe('0.00');
});

test('another company invoice or booking id answers 404 and a closed booking is refused', function (): void {
    $other = CityLedgerTestHelper::company($this->property, ['name' => 'Other Co']);
    $foreignInvoice = CityLedgerTestHelper::invoice($other, ['amount' => '500.00']);
    $foreignBooking = Reservation::factory()->for($this->property)->create(['company_id' => $other->id]);
    $closed = Reservation::factory()->for($this->property)->create(['company_id' => $this->company->id]);
    $route = route('portal.payment-proofs.store', ['property' => $this->property]);
    $send = fn (array $target) => $this->actingAs($this->user)->post($route, [
        'amount' => '100.00',
        'file' => UploadedFile::fake()->createWithContent('slip.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF"),
        ...$target,
    ]);

    $send(['ar_invoice_id' => $foreignInvoice->id])->assertNotFound();
    $send(['reservation_id' => $foreignBooking->id])->assertNotFound();
    $send(['reservation_id' => $closed->id])->assertSessionHasErrors('file');

    expect(PaymentProof::query()->count())->toBe(0);
});

test('an invalid payment method cannot silently select the default transfer method', function (): void {
    $proof = slip($this);
    $this->actingAs($this->owner)->post(route('finance.city-ledger.proofs.accept', [
        'property' => $this->property, 'proof' => $proof,
    ]), ['payment_method_id' => 'abc'])->assertSessionHasErrors('payment_method_id');

    expect($proof->refresh()->status)->toBe(PaymentProofStatus::Submitted);
    $this->assertDatabaseCount('ar_payments', 0);
});

test('a slip cannot be recorded with a method that is not a bank transfer', function (): void {
    $proof = slip($this);
    $cash = PaymentMethod::factory()->for($this->property)->create(['type' => 'cash', 'active' => true]);

    $result = app(AcceptPaymentProof::class)($this->owner, $proof, $cash->id);

    expect($result->refusal)->toBe(PaymentProofResult::REFUSAL_NO_METHOD)
        ->and(ArPayment::query()->count())->toBe(0);
});
