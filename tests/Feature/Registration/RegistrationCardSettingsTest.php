<?php

declare(strict_types=1);

use App\Actions\Property\CreateProperty;
use App\Actions\Registration\SaveRegistrationCardFields;
use App\Actions\Registration\SeedRegistrationCardFields;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Enums\Property\PropertyType;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Registration\RegistrationCardHeader;
use App\Enums\Registration\RegistrationCardScope;
use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Registration\TermsDocument;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function sliceOneFieldPayload(Property $property, array $changes = [], ?array $order = null, string $header = 'compact'): array
{
    $rows = RegistrationCardFieldSetting::query()
        ->where('property_id', $property->id)
        ->ordered()
        ->get();

    $fields = $rows->mapWithKeys(static fn (RegistrationCardFieldSetting $row): array => [
        $row->field->value => $row->visibility->value,
    ])->all();

    return [
        'fields' => [...$fields, ...$changes],
        'order' => $order ?? $rows->map(static fn (RegistrationCardFieldSetting $row): string => $row->field->value)->all(),
        'header' => $header,
    ];
}

test('seeding creates all 19 fields with defaults and preserves edits on repeat seeding', function () {
    $property = PropertyTestHelper::createProperty(live: true);

    app(SeedRegistrationCardFields::class)($property);

    RegistrationCardFieldSetting::query()
        ->where('property_id', $property->id)
        ->where('field', RegistrationCardField::Gender->value)
        ->update(['visibility' => FieldVisibility::Required->value]);

    RegistrationCardFieldSetting::query()
        ->where('property_id', $property->id)
        ->where('field', RegistrationCardField::Phone->value)
        ->delete();

    app(SeedRegistrationCardFields::class)($property);

    $rows = RegistrationCardFieldSetting::query()
        ->where('property_id', $property->id)
        ->ordered()
        ->get();

    expect($rows)->toHaveCount(19)
        ->and($rows->pluck('field')->all())->toBe(RegistrationCardField::cases())
        ->and($rows->firstWhere('field', RegistrationCardField::FullName)->visibility)->toBe(FieldVisibility::Required)
        ->and($rows->firstWhere('field', RegistrationCardField::Gender)->visibility)->toBe(FieldVisibility::Required)
        ->and($rows->firstWhere('field', RegistrationCardField::Phone)->visibility)->toBe(FieldVisibility::Required)
        ->and($rows->firstWhere('field', RegistrationCardField::RatePerNight)->visibility)->toBe(FieldVisibility::Hidden)
        ->and($rows->firstWhere('field', RegistrationCardField::Email)->visibility)->toBe(FieldVisibility::Optional);
});

test('creating a property seeds registration card fields and default terms via PropertyCreated', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $property = app(CreateProperty::class)($admin, 'Seaside Inn', PropertyType::Hotel, 'MY');

    expect(RegistrationCardFieldSetting::query()->where('property_id', $property->id)->count())->toBe(19)
        ->and(TermsDocument::query()->where('property_id', $property->id)->where('is_default', true)->count())->toBe(1);
});

test('general and layout tabs render expected props and layout query count stays bounded', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(SeedRegistrationCardFields::class)($property);

    $this->actingAs($owner)
        ->get(route('property.settings.registration-card.general', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/registration-card/edit')
            ->where('tab', 'general')
            ->where('settings.registration_card_scope', RegistrationCardScope::PrimaryOnly->value)
            ->where('settings.card_required_for_check_in', false)
            ->has('registrationCardScopes', 2)
            ->missing('fields'));

    DB::enableQueryLog();
    DB::flushQueryLog();

    $this->actingAs($owner)
        ->get(route('property.settings.registration-card.layout', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/registration-card/edit')
            ->where('tab', 'layout')
            ->where('header', RegistrationCardHeader::Compact->value)
            ->has('headers', 2)
            ->has('fields', 19)
            ->where('fields.0.field', 'full_name')
            ->where('fields.0.canHide', false)
            ->where('fields.10.field', 'marketing_consent')
            ->where('fields.10.canRequire', false)
            ->where('fields.11.displayOnly', true));

    $queriesSmall = count(DB::getQueryLog());

    // Adding more taxes should not increase the layout query count (fixed O(1))
    Tax::factory()->count(5)->for($property)->create(['enabled' => true, 'foreign_guests_only' => true]);

    DB::flushQueryLog();
    $this->actingAs($owner)
        ->get(route('property.settings.registration-card.layout', $property))
        ->assertOk();
    $queriesLarge = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesLarge)->toBe($queriesSmall);
});

test('settings and field layout can be updated and invalid changes are refused', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(SeedRegistrationCardFields::class)($property);

    $this->actingAs($owner)
        ->put(route('property.settings.registration-card.update', $property), [
            'registration_card_scope' => RegistrationCardScope::EveryAdult->value,
            'card_required_for_check_in' => true,
            'id_document_retention_days' => 90,
            'security_deposit_amount' => '150.00',
        ])
        ->assertRedirect(route('property.settings.registration-card.general', $property));

    $property->settings->refresh();
    expect($property->settings->registration_card_scope)->toBe(RegistrationCardScope::EveryAdult)
        ->and($property->settings->card_required_for_check_in)->toBeTrue()
        ->and($property->settings->id_document_retention_days)->toBe(90)
        ->and($property->settings->security_deposit_amount)->toBe('150.00');

    // Reorder within Guest group and change header to Normal
    $order = array_column(RegistrationCardField::cases(), 'value');
    [$order[1], $order[2]] = [$order[2], $order[1]];

    $this->actingAs($owner)
        ->put(route('property.settings.registration-card.fields.update', $property), sliceOneFieldPayload(
            $property,
            ['gender' => FieldVisibility::Optional->value, 'rate_per_night' => FieldVisibility::Required->value],
            $order,
            RegistrationCardHeader::Normal->value,
        ))
        ->assertRedirect(route('property.settings.registration-card.layout', $property));

    $property->settings->refresh();
    expect($property->settings->registration_card_header)->toBe(RegistrationCardHeader::Normal)
        ->and(RegistrationCardFieldSetting::query()->where('property_id', $property->id)->where('field', 'gender')->value('visibility'))
        ->toBe(FieldVisibility::Optional);

    // FullName cannot be hidden or optional
    $this->actingAs($owner)
        ->put(route('property.settings.registration-card.fields.update', $property), sliceOneFieldPayload($property, ['full_name' => 'hidden']))
        ->assertSessionHasErrors('fields.full_name');

    // MarketingConsent cannot be required
    $this->actingAs($owner)
        ->put(route('property.settings.registration-card.fields.update', $property), sliceOneFieldPayload($property, ['marketing_consent' => 'required']))
        ->assertSessionHasErrors('fields.marketing_consent');

    // Display-only field cannot be optional
    $this->actingAs($owner)
        ->put(route('property.settings.registration-card.fields.update', $property), sliceOneFieldPayload($property, ['room' => 'optional']))
        ->assertSessionHasErrors('fields.room');

    // Duplicate field in order refused
    $dupOrder = $order;
    $dupOrder[0] = $dupOrder[1];
    $this->actingAs($owner)
        ->put(route('property.settings.registration-card.fields.update', $property), sliceOneFieldPayload($property, [], $dupOrder))
        ->assertSessionHasErrors('order.0');

    // Unknown field refused
    $payloadWithUnknown = sliceOneFieldPayload($property);
    $payloadWithUnknown['fields']['bogus_field'] = 'optional';
    $this->actingAs($owner)
        ->put(route('property.settings.registration-card.fields.update', $property), $payloadWithUnknown)
        ->assertSessionHasErrors('fields');

    // Moving a field across groups (non-contiguous groups) refused by Action without writing
    $crossGroupOrder = array_column(RegistrationCardField::cases(), 'value');
    [$crossGroupOrder[0], $crossGroupOrder[18]] = [$crossGroupOrder[18], $crossGroupOrder[0]];
    $saved = app(SaveRegistrationCardFields::class)(
        $property,
        $owner,
        collect(RegistrationCardField::cases())->mapWithKeys(static fn (RegistrationCardField $f): array => [$f->value => $f->defaultVisibility()])->all(),
        array_map(static fn (string $v): RegistrationCardField => RegistrationCardField::from($v), $crossGroupOrder),
        RegistrationCardHeader::Compact,
    );
    expect($saved)->toBeFalse();
});

test('nationality cannot be hidden while an enabled foreign-only tax exists', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(SeedRegistrationCardFields::class)($property);

    $tax = Tax::query()->where('property_id', $property->id)->firstOrFail();
    $tax->update(['enabled' => true, 'foreign_guests_only' => true]);

    $this->actingAs($owner)
        ->put(route('property.settings.registration-card.fields.update', $property), sliceOneFieldPayload($property, [
            'nationality' => FieldVisibility::Hidden->value,
        ]))
        ->assertRedirect(route('property.settings.registration-card.layout', $property));

    expect(RegistrationCardFieldSetting::query()
        ->where('property_id', $property->id)
        ->where('field', RegistrationCardField::Nationality->value)
        ->value('visibility'))
        ->toBe(FieldVisibility::Required);
});

test('unauthorized staff, foreign properties, invalid enums, and array inputs are handled cleanly', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $frontDeskA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);
    app(SeedRegistrationCardFields::class)($propertyA);
    app(SeedRegistrationCardFields::class)($propertyB);

    // Unauthorized staff gets 403
    $this->actingAs($frontDeskA)
        ->get(route('property.settings.registration-card.general', $propertyA))
        ->assertForbidden();

    // Foreign property gets 404
    $this->actingAs($ownerA)
        ->get(route('property.settings.registration-card.general', $propertyB))
        ->assertNotFound();

    // Invalid enums and arrays where scalars expected return 422/302 validation errors, never 500
    $this->actingAs($ownerA)
        ->put(route('property.settings.registration-card.update', $propertyA), [
            'registration_card_scope' => ['not-a-string'],
            'card_required_for_check_in' => ['not-a-bool'],
            'security_deposit_amount' => '1e99999999',
        ])
        ->assertSessionHasErrors(['registration_card_scope', 'card_required_for_check_in', 'security_deposit_amount']);
});

test('room types accept own registration terms document and reject foreign or wrong-kind documents', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    app(SeedRegistrationTerms::class)($propertyA);
    app(SeedRegistrationTerms::class)($propertyB);

    $docA = TermsDocument::query()->where('property_id', $propertyA->id)->firstOrFail();
    $docB = TermsDocument::query()->where('property_id', $propertyB->id)->firstOrFail();
    $letterA = TermsDocument::factory()->for($propertyA)->create(['kind' => TermsDocumentKind::ConfirmationLetter, 'name' => 'Letter']);

    $roomType = RoomType::factory()->for($propertyA)->create();

    $payload = [
        'name' => $roomType->name,
        'sell_unit' => $roomType->sell_unit->value,
        'max_adults' => 2,
        'max_children' => 0,
        'base_occupancy' => 2,
        'terms_document_id' => $docA->id,
    ];

    $this->actingAs($ownerA)
        ->put(route('rooms.room-types.update', [$propertyA, $roomType]), $payload)
        ->assertSessionHasNoErrors();

    expect($roomType->refresh()->terms_document_id)->toBe($docA->id);

    $this->actingAs($ownerA)
        ->put(route('rooms.room-types.update', [$propertyA, $roomType]), [...$payload, 'terms_document_id' => $docB->id])
        ->assertSessionHasErrors('terms_document_id');

    $this->actingAs($ownerA)
        ->put(route('rooms.room-types.update', [$propertyA, $roomType]), [...$payload, 'terms_document_id' => $letterA->id])
        ->assertSessionHasErrors('terms_document_id');
});
