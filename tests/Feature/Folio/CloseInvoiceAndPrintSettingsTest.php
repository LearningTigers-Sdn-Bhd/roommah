<?php

declare(strict_types=1);

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\FolioStatusResult;
use App\Actions\Folio\PostCharge;
use App\Actions\Folio\ReopenFolio;
use App\Actions\Folio\ReverseLine;
use App\Actions\Folio\VoidFolio;
use App\Actions\Payments\RecordPayment;
use App\Actions\Reservations\CloseFolio;
use App\Actions\Staff\SeedDefaultRoles;
use App\Data\Folio\NewChargeData;
use App\Data\Payments\NewPaymentData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\BusinessDates\DocumentType;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TaxRateType;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Property\PdfFont;
use App\Enums\Property\PdfFontSize;
use App\Enums\Property\PdfTableStyle;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\BusinessDates\DocumentSequence;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioInvoiceIssue;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Guests\Guest;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\User;
use App\Services\Folio\Contracts\FolioLock;
use App\Services\Folio\FolioBalance;
use App\Services\Payments\PaymentReceiptBuilder;
use App\Services\Reservations\FolioInvoiceBuilder;
use App\Services\Reservations\FolioVoucher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

function closeStaff(Property $property, array $permissions): User
{
    app(SeedDefaultRoles::class)($property);
    $user = User::factory()->create();
    PropertyMembership::factory()->create(['property_id' => $property->id, 'user_id' => $user->id]);
    setPermissionsTeamId($property->id);
    $role = Role::create(['property_id' => $property->id, 'name' => 'role-'.Str::random(6), 'guard_name' => 'web']);
    $role->syncPermissions(array_map(static fn (PermissionEnum $p): string => $p->value, $permissions));
    $user->assignRole($role);

    return $user;
}

function closeSetup(UnitStatus $unitStatus = UnitStatus::CheckedOut): array
{
    $property = Property::factory()->create(['country_code' => 'MY', 'legal_name' => 'Roommah Suites Sdn Bhd']);
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    BusinessDate::factory()->create([
        'property_id' => $property->id,
        'date' => '2026-12-12',
        'status' => BusinessDateStatus::Open,
    ]);

    $roomCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'ROOM', 'name' => 'Room Revenue',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::Room,
        'system_key' => SystemTransactionCode::RoomRevenue->value, 'is_system' => true, 'active' => true,
    ]);
    $extraCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'MINIBAR', 'name' => 'Minibar',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::FoodAndBeverage, 'active' => true,
    ]);
    $feeCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'FEE', 'name' => 'Card Surcharge',
        'kind' => TransactionKind::Charge, 'category' => TransactionCategory::Fee,
        'system_key' => SystemTransactionCode::FeeRevenue->value, 'is_system' => true, 'active' => true,
    ]);
    $sstCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'SST', 'name' => 'Service Tax 8%',
        'kind' => TransactionKind::Tax, 'category' => TransactionCategory::Tax,
        'system_key' => SystemTransactionCode::SstTax->value, 'is_system' => true, 'active' => true,
    ]);
    $sst = Tax::factory()->create([
        'property_id' => $property->id, 'transaction_code_id' => $sstCode->id,
        'name' => 'SST', 'code' => 'SST', 'rate_type' => TaxRateType::Percent,
        'rate' => '8.00', 'is_inclusive' => false, 'enabled' => true,
        'registration_number' => 'W10-2026-00012345',
    ]);
    $sst->applicableTransactionCodes()->attach([$roomCode->id, $extraCode->id, $feeCode->id]);

    $chargeItem = ChargeItem::factory()->create([
        'property_id' => $property->id, 'transaction_code_id' => $extraCode->id,
        'name' => 'Minibar Water', 'default_amount' => '100.00', 'active' => true,
    ]);

    $cashCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'CASH', 'name' => 'Cash',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Cash, 'active' => true,
    ]);
    $cardCode = TransactionCode::factory()->create([
        'property_id' => $property->id, 'code' => 'CARD', 'name' => 'Visa/Mastercard',
        'kind' => TransactionKind::Payment, 'category' => TransactionCategory::Card, 'active' => true,
    ]);
    $cashMethod = PaymentMethod::factory()->create([
        'property_id' => $property->id, 'name' => 'Cash', 'type' => PaymentMethodType::Cash,
        'transaction_code_id' => $cashCode->id, 'active' => true,
    ]);
    $feeItem = ChargeItem::factory()->create([
        'property_id' => $property->id, 'transaction_code_id' => $feeCode->id,
        'name' => 'Card Surcharge Fee', 'default_amount' => '1.00', 'active' => true,
    ]);
    $cardMethod = PaymentMethod::factory()->create([
        'property_id' => $property->id, 'name' => 'Credit Card', 'type' => PaymentMethodType::Card,
        'transaction_code_id' => $cardCode->id, 'active' => true,
        'surcharge_type' => SurchargeType::Percent, 'surcharge_value' => '2.00',
        'surcharge_charge_item_id' => $feeItem->id,
    ]);

    $guest = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Aina Rahman']);
    $reservation = Reservation::factory()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id]);
    $unit = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'status' => $unitStatus,
        'arrival_date' => '2026-12-10',
        'departure_date' => '2026-12-12',
        'checked_in_at' => in_array($unitStatus, [UnitStatus::CheckedIn, UnitStatus::CheckedOut], true) ? now()->subDays(2) : null,
        'checked_out_at' => $unitStatus === UnitStatus::CheckedOut ? now()->subHour() : null,
    ]);

    return compact('property', 'roomCode', 'extraCode', 'sst', 'chargeItem', 'cashMethod', 'cardMethod', 'guest', 'reservation', 'unit');
}

test('close refuses nonzero balance, in-house units, and incoming scheduled charges without consuming invoice numbers', function (): void {
    $ctx = closeSetup(UnitStatus::CheckedIn);
    $staff = closeStaff($ctx['property'], [PermissionEnum::FolioClose]);
    $folio = app(CreateFolio::class)($ctx['reservation'], $ctx['unit']);

    // 1. In-house unit refuses close and consumes no invoice number.
    $r1 = app(CloseFolio::class)($staff, $ctx['property'], $ctx['reservation'], $folio);
    expect($r1->refusal)->toBe(FolioStatusResult::REFUSAL_UNITS_IN_HOUSE);

    // 2. Third-party folio CAN close while unit is in-house (case A7) when zero balance and no incoming scheduled charges.
    $thirdParty = app(CreateFolio::class)->thirdParty($ctx['reservation'], $ctx['guest'], null);
    $rTp = app(CloseFolio::class)($staff, $ctx['property'], $ctx['reservation'], $thirdParty);
    expect($rTp->isOk())->toBeTrue()
        ->and($rTp->invoiceNumber)->not->toBeNull();

    // Switch unit to Confirmed and add an unposted scheduled night -> refused as incoming scheduled charges.
    $ctx['unit']->forceFill(['status' => UnitStatus::Confirmed, 'checked_in_at' => null, 'checked_out_at' => null])->save();
    UnitNight::factory()->create([
        'reservation_unit_id' => $ctx['unit']->id,
        'date' => '2026-12-12',
        'base_amount' => '200.00',
        'amount' => '200.00',
    ]);

    $seqBefore = DocumentSequence::query()
        ->where('property_id', $ctx['property']->id)
        ->where('type', DocumentType::Invoice->value)
        ->value('last_number');

    $rScheduled = app(CloseFolio::class)($staff, $ctx['property'], $ctx['reservation'], $folio);
    expect($rScheduled->refusal)->toBe(FolioStatusResult::REFUSAL_RECEIVES_SCHEDULED);

    $ctx['roomCode']->update(['active' => false]);
    $rIncomplete = app(CloseFolio::class)($staff, $ctx['property'], $ctx['reservation'], $folio);
    expect($rIncomplete->refusal)->toBe(FolioStatusResult::REFUSAL_RECEIVES_SCHEDULED);

    // Remove the unposted night and mark unit checked out, then post an unpaid charge -> refused as balance_not_zero.
    UnitNight::query()->where('reservation_unit_id', $ctx['unit']->id)->delete();
    $ctx['unit']->forceFill(['status' => UnitStatus::CheckedOut, 'checked_in_at' => now()->subDays(2), 'checked_out_at' => now()->subHour()])->save();
    app(PostCharge::class)($staff, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['chargeItem']->id,
        transactionCodeId: null,
        description: 'Minibar',
        quantity: 1,
        unitAmount: '100.00',
        idempotencyKey: 'close-unpaid-1',
        folioId: $folio->id,
        serviceDate: '2026-12-12',
    ));

    $rUnpaid = app(CloseFolio::class)($staff, $ctx['property'], $ctx['reservation'], $folio);
    expect($rUnpaid->refusal)->toBe(FolioStatusResult::REFUSAL_BALANCE_NOT_ZERO);

    $seqAfter = DocumentSequence::query()
        ->where('property_id', $ctx['property']->id)
        ->where('type', DocumentType::Invoice->value)
        ->value('last_number');

    expect($seqAfter)->toBe($seqBefore);
});

test('reopen then reclose issues a new invoice number and preserves the immutable prior issue record', function (): void {
    $ctx = closeSetup();
    $staff = closeStaff($ctx['property'], [PermissionEnum::FolioClose, PermissionEnum::FolioReopen]);
    $folio = app(CreateFolio::class)($ctx['reservation'], $ctx['unit']);

    $first = app(CloseFolio::class)($staff, $ctx['property'], $ctx['reservation'], $folio);
    expect($first->isOk())->toBeTrue();
    $firstNumber = (string) $first->invoiceNumber;

    $reopened = app(ReopenFolio::class)($staff, $folio->fresh());
    expect($reopened->isOk())->toBeTrue()
        ->and($reopened->folio->status)->toBe(FolioStatus::Open)
        ->and($reopened->folio->invoice_number)->toBeNull();

    $second = app(CloseFolio::class)($staff, $ctx['property'], $ctx['reservation'], $folio->fresh());
    expect($second->isOk())->toBeTrue();
    $secondNumber = (string) $second->invoiceNumber;

    expect($secondNumber)->not->toBe($firstNumber);

    $issues = FolioInvoiceIssue::query()
        ->where('folio_id', $folio->id)
        ->orderBy('id')
        ->pluck('invoice_number')
        ->all();

    expect($issues)->toBe([$firstNumber, $secondNumber]);

    // Append-only trigger blocks updates and deletes on folio_invoice_issues.
    $issue = FolioInvoiceIssue::query()->where('folio_id', $folio->id)->firstOrFail();
    expect(fn () => DB::table('folio_invoice_issues')->where('id', $issue->id)->update(['invoice_number' => 'TAMPERED']))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('folio_invoice_issues')->where('id', $issue->id)->delete())
        ->toThrow(QueryException::class);
});

test('FolioLock contract refuses reopen and VoidFolio refuses folios with lines', function (): void {
    $ctx = closeSetup();
    $staff = closeStaff($ctx['property'], [PermissionEnum::FolioClose, PermissionEnum::FolioReopen]);
    $folio = app(CreateFolio::class)($ctx['reservation'], $ctx['unit']);

    // Close then bind a locking FolioLock implementation (simulating Phase 21 E-Invoice lock).
    expect(app(CloseFolio::class)($staff, $ctx['property'], $ctx['reservation'], $folio)->isOk())->toBeTrue();

    app()->bind(FolioLock::class, static fn (): FolioLock => new class implements FolioLock
    {
        public function lockReason(Folio $folio): ?string
        {
            return 'Locked by validated LHDN e-invoice.';
        }
    });

    $lockedReopen = app(ReopenFolio::class)($staff, $folio->fresh());
    expect($lockedReopen->refusal)->toBe(FolioStatusResult::REFUSAL_FOLIO_LOCKED)
        ->and($lockedReopen->reason)->toBe('Locked by validated LHDN e-invoice.');

    // Void empty open folio succeeds; void folio with lines refuses.
    $emptyFolio = app(CreateFolio::class)->thirdParty($ctx['reservation'], $ctx['guest'], null);
    $rule = FolioRoutingRule::factory()->create([
        'reservation_id' => $ctx['reservation']->id,
        'target_folio_id' => $emptyFolio->id,
    ]);
    expect(app(VoidFolio::class)($staff, $emptyFolio)->refusal)->toBe(FolioStatusResult::REFUSAL_RECEIVES_SCHEDULED);
    $rule->delete();

    expect(app(VoidFolio::class)($staff, $emptyFolio)->isOk())->toBeTrue()
        ->and($emptyFolio->fresh()->status)->toBe(FolioStatus::Voided);

    $busyFolio = app(CreateFolio::class)($ctx['reservation'], null);
    app(PostCharge::class)($staff, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['chargeItem']->id,
        transactionCodeId: null,
        description: 'Water',
        quantity: 1,
        unitAmount: '10.00',
        idempotencyKey: 'void-busy-1',
        folioId: $busyFolio->id,
        serviceDate: '2026-12-12',
    ));
    expect(app(VoidFolio::class)($staff, $busyFolio)->refusal)->toBe(FolioStatusResult::REFUSAL_FOLIO_HAS_LINES);
});

test('invoice and receipt PDFs match exact ledger amounts, enforce permissions, and return 404 for foreign or invalid records', function (): void {
    $ctx = closeSetup();
    $staff = closeStaff($ctx['property'], [
        PermissionEnum::FolioClose,
        PermissionEnum::FolioPrintVoucher,
        PermissionEnum::PaymentRecord,
    ]);
    $noPrintStaff = closeStaff($ctx['property'], [PermissionEnum::ReservationsView]);

    $folio = app(CreateFolio::class)($ctx['reservation'], $ctx['unit']);

    // Post charge + tax (100.00 + 8.00 = 108.00), plus a second charge that gets reversed (should cancel cleanly).
    app(PostCharge::class)($staff, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['chargeItem']->id,
        transactionCodeId: null,
        description: 'Minibar Water',
        quantity: 1,
        unitAmount: '100.00',
        idempotencyKey: 'inv-charge-1',
        folioId: $folio->id,
        serviceDate: '2026-12-12',
    ));
    $toReverse = app(PostCharge::class)($staff, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['chargeItem']->id,
        transactionCodeId: null,
        description: 'Wrong Charge',
        quantity: 1,
        unitAmount: '25.00',
        idempotencyKey: 'inv-charge-rev-1',
        folioId: $folio->id,
        serviceDate: '2026-12-12',
    ))->lines[0];
    app(ReverseLine::class)($staff, $toReverse, 'Posted in error');

    // Pay 108.00 with Card (2% surcharge = 2.16 + 8% SST = 0.17 => total collected 110.33).
    $payResult = app(RecordPayment::class)(
        actor: $staff,
        reservation: $ctx['reservation'],
        folio: $folio,
        unit: null,
        data: new NewPaymentData(
            paymentMethodId: $ctx['cardMethod']->id,
            purpose: PaymentPurpose::Settlement,
            amount: '108.00',
            reference: 'AUTH-991',
            idempotencyKey: 'inv-pay-1',
        ),
    );
    expect($payResult->isRefused())->toBeFalse()
        ->and(app(FolioBalance::class)->forFolio($folio))->toBe('0.00');

    // Open folio invoice PDF returns 404.
    $this->actingAs($staff)
        ->get(route('reservations.folios.invoice', [$ctx['property'], $ctx['reservation'], $folio]))
        ->assertNotFound();

    // Close via HTTP route.
    $this->actingAs($staff)
        ->post(route('reservations.folios.close', [$ctx['property'], $ctx['reservation'], $folio]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $folio->refresh();
    expect($folio->status)->toBe(FolioStatus::Closed);

    // Verify exact ledger match in FolioInvoiceBuilder.
    $invoiceData = app(FolioInvoiceBuilder::class)->build($ctx['property'], $ctx['reservation'], $folio);
    expect($invoiceData['chargesTotal'])->toBe('110.33')
        ->and($invoiceData['paid'])->toBe('110.33')
        ->and($invoiceData['balance'])->toBe('0.00')
        ->and($invoiceData['invoiceNumber'])->toBe($folio->invoice_number);

    // Invoice PDF renders cleanly with %PDF- signature.
    $invoiceResponse = $this->actingAs($staff)
        ->get(route('reservations.folios.invoice', [$ctx['property'], $ctx['reservation'], $folio]));
    $invoiceResponse->assertOk();
    expect(str_starts_with((string) $invoiceResponse->getContent(), '%PDF-'))->toBeTrue();

    // Missing folio.print-voucher permission returns 403.
    $this->actingAs($noPrintStaff)
        ->get(route('reservations.folios.invoice', [$ctx['property'], $ctx['reservation'], $folio]))
        ->assertForbidden();

    // Receipt builder and PDF match exact surcharge math.
    $payment = $payResult->payment;
    $receiptData = app(PaymentReceiptBuilder::class)->build($ctx['property'], $payment);
    expect($receiptData['amountPaid'])->toBe('108.00')
        ->and($receiptData['surcharge'])->toBe('2.16')
        ->and($receiptData['surchargeTax'])->toBe('0.17')
        ->and($receiptData['total'])->toBe('110.33');

    $receiptResponse = $this->actingAs($staff)
        ->get(route('reservations.folios.payments.receipt', [$ctx['property'], $ctx['reservation'], $folio, $payment]));
    $receiptResponse->assertOk();
    expect(str_starts_with((string) $receiptResponse->getContent(), '%PDF-'))->toBeTrue();

    // Missing payment.record permission returns 403.
    $this->actingAs($noPrintStaff)
        ->get(route('reservations.folios.payments.receipt', [$ctx['property'], $ctx['reservation'], $folio, $payment]))
        ->assertForbidden();

    // Foreign property folio returns 404.
    $otherProp = Property::factory()->create();
    $otherStaff = closeStaff($otherProp, [PermissionEnum::FolioPrintVoucher, PermissionEnum::PaymentRecord]);
    $this->actingAs($otherStaff)
        ->get(route('reservations.folios.invoice', [$otherProp, $ctx['reservation'], $folio]))
        ->assertNotFound();
});

test('vouchers print only selected statement rows and enforce property, folio, and print access', function (): void {
    $ctx = closeSetup();
    $property = $ctx['property'];
    $reservation = $ctx['reservation'];
    $staff = closeStaff($property, [PermissionEnum::FolioPrintVoucher]);
    $noPrintStaff = closeStaff($property, [PermissionEnum::ReservationsView]);
    $folio = app(CreateFolio::class)($reservation, $ctx['unit']);
    $posted = app(PostCharge::class)($staff, $ctx['unit'], new NewChargeData(
        chargeItemId: $ctx['chargeItem']->id,
        transactionCodeId: null,
        description: 'Minibar Water',
        quantity: 1,
        unitAmount: '100.00',
        idempotencyKey: 'voucher-charge',
        folioId: $folio->id,
        serviceDate: '2026-12-12',
    ))->lines;
    $lineIds = array_map(static fn ($line): int => $line->id, $posted);
    $document = app(FolioVoucher::class)->build($property, $reservation, (string) $folio->id, $lineIds, []);
    expect($document['total'])->toBe('108.00')->and($document['rows'])->toHaveCount(2);

    $parameters = [$property, $reservation, $folio, 'lines' => $lineIds];
    $url = route('reservations.folios.voucher', $parameters);
    $response = $this->actingAs($staff)->get($url)->assertOk();
    expect(str_starts_with((string) $response->getContent(), '%PDF-'))->toBeTrue();
    $this->actingAs($noPrintStaff)->get($url)->assertForbidden();

    $other = Property::factory()->create();
    $otherStaff = closeStaff($other, [PermissionEnum::FolioPrintVoucher]);
    $this->actingAs($otherStaff)
        ->get(route('reservations.folios.voucher', [$other, $reservation, $folio, 'lines' => $lineIds]))
        ->assertNotFound();

    $anotherFolio = app(CreateFolio::class)->thirdParty($reservation, $ctx['guest'], null);
    $this->actingAs($staff)
        ->get(route('reservations.folios.voucher', [$property, $reservation, $anotherFolio, 'lines' => $lineIds]))
        ->assertNotFound();
    app(ReverseLine::class)($staff, $posted[0], 'Wrong charge');
    $this->get($url)->assertUnprocessable();

    $unit = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'status' => UnitStatus::Confirmed,
        'arrival_date' => '2026-12-12',
        'departure_date' => '2026-12-13',
    ]);
    $night = UnitNight::factory()->create([
        'reservation_unit_id' => $unit->id,
        'date' => '2026-12-12',
        'base_amount' => '200.00',
        'amount' => '200.00',
    ]);
    $this->get(route('reservations.units.voucher', [$property, $reservation, $unit, 'scheduled' => ['night:'.$night->id]]))
        ->assertOk();
});

test('print settings page, update, property-scoped tax numbers, and permissions', function (): void {
    $ctx = closeSetup();
    $admin = closeStaff($ctx['property'], [PermissionEnum::SettingsManage]);
    $viewer = closeStaff($ctx['property'], [PermissionEnum::ReservationsView]);

    $otherProp = Property::factory()->create();
    $otherTaxCode = TransactionCode::factory()->create([
        'property_id' => $otherProp->id, 'code' => 'OTAX', 'name' => 'Other Tax',
        'kind' => TransactionKind::Tax, 'category' => TransactionCategory::Tax, 'active' => true,
    ]);
    $otherTax = Tax::factory()->create([
        'property_id' => $otherProp->id, 'transaction_code_id' => $otherTaxCode->id,
        'name' => 'Other SST', 'code' => 'OSST', 'rate_type' => TaxRateType::Percent, 'rate' => '6.00',
    ]);

    // Viewer without settings.manage gets 403.
    $this->actingAs($viewer)
        ->get(route('property.settings.printing', $ctx['property']))
        ->assertForbidden();

    // GET returns defaults without creating a DB row.
    $this->actingAs($admin)
        ->get(route('property.settings.printing', $ctx['property']))
        ->assertOk();
    expect(PrintSetting::query()->where('property_id', $ctx['property']->id)->exists())->toBeFalse();

    // PUT with foreign tax_id fails validation (422 / session error).
    $this->actingAs($admin)
        ->put(route('property.settings.printing.update', $ctx['property']), [
            'font' => PdfFont::Modern->value,
            'font_size' => PdfFontSize::Small->value,
            'table_style' => PdfTableStyle::Shaded->value,
            'tax_ids' => [$otherTax->id],
        ])
        ->assertSessionHasErrors('tax_ids.0');

    // Valid PUT saves settings and property-scoped tax_ids.
    $this->actingAs($admin)
        ->put(route('property.settings.printing.update', $ctx['property']), [
            'font' => PdfFont::Modern->value,
            'font_size' => PdfFontSize::Large->value,
            'table_style' => PdfTableStyle::Shaded->value,
            'show_tin' => true,
            'show_signature_lines' => true,
            'footer_text' => 'Thank you for staying with Roommah Suites.',
            'bank_details' => 'Maybank 512345678901',
            'tax_ids' => [$ctx['sst']->id],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $saved = PrintSetting::query()->where('property_id', $ctx['property']->id)->with('taxes')->firstOrFail();
    expect($saved->font)->toBe(PdfFont::Modern)
        ->and($saved->font_size)->toBe(PdfFontSize::Large)
        ->and($saved->table_style)->toBe(PdfTableStyle::Shaded)
        ->and($saved->show_tin)->toBeTrue()
        ->and($saved->show_signature_lines)->toBeTrue()
        ->and($saved->footer_text)->toBe('Thank you for staying with Roommah Suites.')
        ->and($saved->taxes->pluck('id')->all())->toBe([$ctx['sst']->id]);
});

test('two independent PostgreSQL connections competing to close the same folio issue exactly one invoice number', function (): void {
    $database = (string) DB::connection()->getDatabaseName();
    config(['database.connections.pgsql_direct_close' => array_merge(config('database.connections.pgsql'), ['database' => $database])]);
    $direct = DB::connection('pgsql_direct_close');

    $propertyId = null;
    $userId = null;
    $folioId = null;

    try {
        $propertyId = (int) $direct->table('properties')->insertGetId([
            'code' => 'RH'.random_int(100000, 999999),
            'name' => 'Race Close Hotel',
            'status' => 'live',
            'country_code' => 'MY',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $direct->table('property_settings')->insert([
            'property_id' => $propertyId,
            'currency' => 'MYR',
            'time_zone' => 'Asia/Kuala_Lumpur',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $direct->table('business_dates')->insert([
            'property_id' => $propertyId,
            'date' => '2026-12-12',
            'status' => BusinessDateStatus::Open->value,
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userId = (int) $direct->table('users')->insertGetId([
            'name' => 'Race Staff',
            'email' => 'race-close-'.Str::random(6).'@example.com',
            'password' => bcrypt('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $guestId = (int) $direct->table('guests')->insertGetId([
            'property_id' => $propertyId,
            'full_name' => 'Race Guest',
            'name_key' => 'race guest',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sourceId = (int) $direct->table('booking_sources')->insertGetId([
            'property_id' => $propertyId,
            'name' => 'Walk-in',
            'type' => 'walk_in',
            'is_system' => true,
            'is_active' => true,
            'sort_order' => 1,
            'badge_icon' => 'footprints',
            'badge_color' => 'teal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $reservationId = (int) $direct->table('reservations')->insertGetId([
            'property_id' => $propertyId,
            'booker_guest_id' => $guestId,
            'booking_source_id' => $sourceId,
            'reference' => 'RM-RACE-'.strtoupper(Str::random(5)),
            'short_code' => strtoupper(Str::random(6)),
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $folioId = (int) $direct->table('folios')->insertGetId([
            'property_id' => $propertyId,
            'reservation_id' => $reservationId,
            'number' => 'F-RACE-001',
            'type' => FolioType::Master->value,
            'status' => FolioStatus::Open->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$actor = App\Models\User::query()->findOrFail((int) $argv[1]);
$property = App\Models\Property\Property::query()->findOrFail((int) $argv[2]);
$reservation = App\Models\Reservations\Reservation::query()->findOrFail((int) $argv[3]);
$folio = App\Models\Folio\Folio::query()->findOrFail((int) $argv[4]);
$barrierFile = $argv[5];

file_put_contents($barrierFile, '1', FILE_APPEND | LOCK_EX);
$deadline = microtime(true) + 5.0;
while (strlen((string) file_get_contents($barrierFile)) < 2 && microtime(true) < $deadline) {
    usleep(5000);
}

$result = $app->make(App\Actions\Reservations\CloseFolio::class)($actor, $property, $reservation, $folio);
echo $result->isRefused() ? 'REFUSED:'.$result->refusal : 'CLOSED:'.$result->invoiceNumber;
PHP;

        $barrierFile = tempnam(sys_get_temp_dir(), 'rm_close_barrier_');
        expect($barrierFile)->toBeString();

        try {
            $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'DB_DATABASE' => $database]);
            $args = [(string) $userId, (string) $propertyId, (string) $reservationId, (string) $folioId, (string) $barrierFile];
            $p1 = new Process([PHP_BINARY, '-r', $script, ...$args], base_path(), $env);
            $p2 = new Process([PHP_BINARY, '-r', $script, ...$args], base_path(), $env);
            $p1->start();
            $p2->start();
            $p1->wait();
            $p2->wait();

            $outputs = [trim($p1->getOutput()), trim($p2->getOutput())];
            sort($outputs);

            expect($p1->isSuccessful())->toBeTrue($p1->getErrorOutput())
                ->and($p2->isSuccessful())->toBeTrue($p2->getErrorOutput())
                ->and(str_starts_with($outputs[0], 'CLOSED:'))->toBeTrue(implode(' | ', $outputs))
                ->and($outputs[1])->toBe('REFUSED:not_open')
                ->and($direct->table('folio_invoice_issues')->where('property_id', $propertyId)->count())->toBe(1)
                ->and((int) $direct->table('document_sequences')->where('property_id', $propertyId)->where('type', DocumentType::Invoice->value)->value('last_number'))->toBe(1);
        } finally {
            @unlink((string) $barrierFile);
        }
    } finally {
        if ($propertyId !== null) {
            $direct->statement('ALTER TABLE folio_invoice_issues DISABLE TRIGGER folio_invoice_issues_no_update_delete');
            $direct->table('folio_invoice_issues')->where('property_id', $propertyId)->delete();
            $direct->statement('ALTER TABLE folio_invoice_issues ENABLE TRIGGER folio_invoice_issues_no_update_delete');
            $direct->table('folios')->where('property_id', $propertyId)->delete();
            $direct->table('activity_log')->where('property_id', $propertyId)->delete();
            if ($folioId !== null) {
                $direct->table('activity_log')->where('subject_id', $folioId)->delete();
            }
            $direct->table('document_sequences')->where('property_id', $propertyId)->delete();
            $direct->table('property_document_prefix_histories')->where('property_id', $propertyId)->delete();
            $direct->table('reservations')->where('property_id', $propertyId)->delete();
            $direct->table('booking_sources')->where('property_id', $propertyId)->delete();
            $direct->table('guests')->where('property_id', $propertyId)->delete();
            $direct->table('business_dates')->where('property_id', $propertyId)->delete();
            $direct->table('property_settings')->where('property_id', $propertyId)->delete();
            $direct->table('properties')->where('id', $propertyId)->delete();
            if ($userId !== null) {
                $direct->table('users')->where('id', $userId)->delete();
            }
        }
        DB::purge('pgsql_direct_close');
    }
});
