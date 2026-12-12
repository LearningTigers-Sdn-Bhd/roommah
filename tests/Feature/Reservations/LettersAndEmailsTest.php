<?php

declare(strict_types=1);

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Reservations\GuestEmailKey;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Notifications\Reservations\ReservationGuestNotification;
use App\Services\Reservations\BookingSummaryBuilder;
use App\Services\Reservations\ConfirmationLetterBuilder;
use App\Support\SafePdfFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\PropertyTestHelper;

function createDocReservation(): array
{
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    $property = PropertyTestHelper::createProperty(live: true);
    BusinessDate::factory()->for($property)->create(['date' => '2026-12-20', 'status' => 'open']);
    $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe']);
    $plan = RatePlan::factory()->for($property)->create(['name' => 'BAR']);
    $source = BookingSource::factory()->for($property)->create();
    $booker = Guest::factory()->for($property)->create([
        'full_name' => 'Ali <script>alert(1)</script> Bin Abu',
        'email' => 'ali@example.com',
        'nationality_code' => 'MY',
    ]);
    $reservation = Reservation::factory()->for($property)->create([
        'booker_guest_id' => $booker->id,
        'booking_source_id' => $source->id,
    ]);
    $unit = ReservationUnit::factory()->create([
        'property_id' => $property->id,
        'reservation_id' => $reservation->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'arrival_date' => '2026-12-20',
        'departure_date' => '2026-12-22',
    ]);
    UnitNight::factory()->create([
        'reservation_unit_id' => $unit->id,
        'date' => '2026-12-20',
        'rate_plan_id' => $plan->id,
        'base_amount' => '200.00',
        'amount' => '200.00',
    ]);

    return compact('property', 'booker', 'reservation', 'unit');
}

test('SafePdfFactory enforces SEC-16 options and strips raw HTML/scripts from Markdown', function (): void {
    $s = createDocReservation();
    $factory = app(SafePdfFactory::class);

    $pdf = $factory->fromView('pdf.booking-summary', app(BookingSummaryBuilder::class)->build($s['property'], $s['reservation']));
    $options = $pdf->getDomPDF()->getOptions();

    expect($options->isRemoteEnabled())->toBeFalse()
        ->and($options->isPhpEnabled())->toBeFalse()
        ->and($options->isJavascriptEnabled())->toBeFalse()
        ->and(array_keys($options->getAllowedProtocols()))->toBe(['file://', 'data://']);

    // Markdown raw HTML & remote img/script tags are stripped
    $sanitized = $factory->renderMarkdown('Hello <script>evil()</script><img src="https://evil.example/x.png"> **bold**');
    expect($sanitized)->not->toContain('<script>')
        ->and($sanitized)->not->toContain('<img')
        ->and($sanitized)->not->toContain('https://evil.example')
        ->and($sanitized)->toContain('<strong>bold</strong>');

    // Dynamic booker name with <script> is escaped in confirmation letter
    $data = app(ConfirmationLetterBuilder::class)->build($s['property'], $s['reservation']);
    expect($data['bodyHtml'])->not->toContain('<script>');
});

test('confirmation letter, booking summary, and list export PDFs enforce permissions and return valid PDFs', function (): void {
    $s = createDocReservation();
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $housekeeping = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Housekeeping);
    $frontDesk = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::FrontDesk);

    $this->actingAs($housekeeping)
        ->get(route('reservations.confirmation-letter.pdf', ['property' => $s['property'], 'reservation' => $s['reservation']]))
        ->assertForbidden();

    $this->actingAs($frontDesk)
        ->get(route('reservations.confirmation-letter.pdf', ['property' => $otherProperty, 'reservation' => $s['reservation']]))
        ->assertNotFound();

    $role = Role::query()->create(['property_id' => $s['property']->id, 'name' => 'Reservation details only', 'guard_name' => 'web']);
    setPermissionsTeamId($s['property']->id);
    $role->givePermissionTo('reservations.view', 'reservations.manage');
    $limited = PropertyTestHelper::addStaff($s['property'], $role);
    $params = ['property' => $s['property'], 'reservation' => $s['reservation']];
    $this->actingAs($limited)->get(route('reservations.confirmation-letter.pdf', $params))->assertForbidden();
    $this->get(route('reservations.booking-summary.pdf', $params))->assertForbidden();
    $this->post(route('reservations.email.send', $params), [
        'email_key' => GuestEmailKey::BookingSummary->value,
        'recipient_email' => 'guest@example.com',
    ])->assertForbidden();

    $letterRes = $this->actingAs($frontDesk)
        ->get(route('reservations.confirmation-letter.pdf', ['property' => $s['property'], 'reservation' => $s['reservation']]))
        ->assertOk();
    expect($letterRes->getContent())->toStartWith('%PDF-');

    $summaryRes = $this->actingAs($frontDesk)
        ->get(route('reservations.booking-summary.pdf', ['property' => $s['property'], 'reservation' => $s['reservation']]))
        ->assertOk();
    expect($summaryRes->getContent())->toStartWith('%PDF-');

    $listPdf = $this->actingAs($frontDesk)
        ->get(route('reservations.export.pdf', ['property' => $s['property'], 'filter' => ['tab' => 'arrivals']]))
        ->assertOk();
    expect($listPdf->getContent())->toStartWith('%PDF-');
});

test('guest email templates support defaults, overrides, placeholder validation, and reset', function (): void {
    $s = createDocReservation();
    $frontDesk = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::FrontDesk);
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);

    $this->actingAs($frontDesk)
        ->get(route('settings.guest-emails.index', ['property' => $s['property']]))
        ->assertForbidden();

    $this->actingAs($manager)
        ->get(route('settings.guest-emails.index', ['property' => $s['property']]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/guest-emails/index')
            ->has('templates', 2)
            ->where('templates.0.is_custom', false));

    // Unknown placeholder refused
    $this->actingAs($manager)
        ->put(route('settings.guest-emails.update', ['property' => $s['property'], 'email' => GuestEmailKey::BookingConfirmation->value]), [
            'subject' => 'Hi {unknown_field}',
            'body' => 'Welcome to {hotel_name}',
        ])
        ->assertSessionHasErrors('body');

    // Valid override saved
    $this->actingAs($manager)
        ->put(route('settings.guest-emails.update', ['property' => $s['property'], 'email' => GuestEmailKey::BookingConfirmation->value]), [
            'subject' => 'Confirmed: {reference} at {hotel_name}',
            'body' => 'Dear {guest_name}, see you on {stay_dates}.',
        ])
        ->assertRedirect(route('settings.guest-emails.index', ['property' => $s['property']]));

    $this->actingAs($manager)
        ->get(route('settings.guest-emails.index', ['property' => $s['property']]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('templates.0.is_custom', true)
            ->where('templates.0.subject', 'Confirmed: {reference} at {hotel_name}'));

    // Reset back to default
    $this->actingAs($manager)
        ->delete(route('settings.guest-emails.reset', ['property' => $s['property'], 'email' => GuestEmailKey::BookingConfirmation->value]))
        ->assertRedirect(route('settings.guest-emails.index', ['property' => $s['property']]));

    $this->actingAs($manager)
        ->get(route('settings.guest-emails.index', ['property' => $s['property']]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('templates.0.is_custom', false));
});

test('sending reservation guest email dispatches after commit with PDF attachment and logs activity', function (): void {
    Notification::fake();

    $s = createDocReservation();
    $frontDesk = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::FrontDesk);

    $this->actingAs($frontDesk)
        ->post(route('reservations.email.send', ['property' => $s['property'], 'reservation' => $s['reservation']]), [
            'email_key' => GuestEmailKey::BookingConfirmation->value,
            'recipient_email' => 'guest@example.com',
        ])
        ->assertRedirect(route('reservations.show', ['property' => $s['property'], 'reservation' => $s['reservation']]));

    Notification::assertSentTo(
        new AnonymousNotifiable,
        ReservationGuestNotification::class,
        function (ReservationGuestNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($s): bool {
            return ($notifiable->routes['mail'] ?? null) === 'guest@example.com'
                && str_contains($notification->emailSubject, $s['reservation']->reference)
                && $notification->attachmentPdfBase64 !== null
                && str_starts_with((string) base64_decode($notification->attachmentPdfBase64, true), '%PDF-');
        },
    );

    expect(Activity::query()->where('property_id', $s['property']->id)->where('event', 'reservation.email_sent')->exists())->toBeTrue();
});

test('documents label posted balances and honor cancellation policy and payment detail switches', function (): void {
    $s = createDocReservation();
    $manager = PropertyTestHelper::addStaff($s['property'], DefaultRoleEnum::Manager);
    RoomRevenuePolicy::query()->where('property_id', $s['property']->id)
        ->where('code', SystemTransactionCode::CancellationRevenue->value)
        ->update(['text_en' => 'Cancellation terms for this property.']);
    PropertyBankAccount::factory()->for($s['property'])->create([
        'bank_name' => 'Example Bank', 'active' => true,
    ]);

    $summary = app(BookingSummaryBuilder::class);
    $html = view('pdf.booking-summary', $summary->build($s['property'], $s['reservation']))->render();
    expect($html)->toContain('Posted balance', 'Scheduled charges may still be due', 'Cancellation terms for this property.', 'Example Bank')
        ->and(view('pdf.booking-summary', $summary->build($s['property'], $s['reservation'], withoutPrices: true))->render())
        ->not->toContain('Posted balance', 'Example Bank');

    $this->actingAs($manager)->put(route('reservations.confirmation-letter.update', [
        'property' => $s['property'], 'reservation' => $s['reservation'],
    ]), [
        'body' => 'Thank you for your booking.',
        'show_cancellation_policy' => false,
        'show_payment_details' => true,
    ])->assertSessionHasNoErrors();

    $letter = app(ConfirmationLetterBuilder::class)->build($s['property'], $s['reservation']);
    expect(view('pdf.confirmation-letter', $letter)->render())->toContain('Example Bank')
        ->not->toContain('Cancellation terms for this property.');
});

test('cancellation snapshots and their steps are bound to the same property', function (): void {
    $s = createDocReservation();
    $other = PropertyTestHelper::createProperty(live: true);
    $term = [
        'reservation_id' => $s['reservation']->id,
        'charge_mode' => 'percentage',
        'percent_basis' => 'booked_rate',
        'applies_to' => 'first_night',
        'text_en' => 'Example cancellation terms.',
        'text_ms' => 'Contoh syarat pembatalan.',
    ];

    expect(fn () => DB::transaction(fn () => DB::table('reservation_cancellation_terms')->insert($term + ['property_id' => $other->id])))
        ->toThrow(QueryException::class, 'cancellation_terms_reservation_property_fk');

    $termId = DB::table('reservation_cancellation_terms')->insertGetId($term + ['property_id' => $s['property']->id]);
    $step = ['reservation_cancellation_term_id' => $termId, 'days_before' => 2, 'percent' => '10.00'];

    expect(fn () => DB::transaction(fn () => DB::table('reservation_cancellation_term_steps')->insert($step + ['property_id' => $other->id])))
        ->toThrow(QueryException::class, 'cancellation_steps_term_property_fk')
        ->and(DB::table('reservation_cancellation_term_steps')->insert($step + ['property_id' => $s['property']->id]))->toBeTrue();
});
