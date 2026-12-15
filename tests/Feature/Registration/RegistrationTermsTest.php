<?php

declare(strict_types=1);

use App\Actions\Registration\ApplyTermsPreset;
use App\Actions\Registration\CreateTermsDocument;
use App\Actions\Registration\DeleteTermsDocument;
use App\Actions\Registration\PublishRegistrationTerms;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Actions\Staff\SyncPermissions;
use App\Enums\Property\Locale;
use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Registration\TermsPreset;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\Registration\TermsDocument;
use App\Models\Rooms\RoomType;
use App\Models\Staff\Role;
use App\Services\Registration\TermsRenderer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Permission\Models\Permission;
use Tests\Support\PropertyTestHelper;

test('every preset ships in both languages with version, 3 to 5 checklist items, and known placeholders', function (TermsPreset $preset, Locale $locale) {
    $renderer = app(TermsRenderer::class);
    $body = $preset->body($locale);

    expect($preset->version($locale))->toBeGreaterThanOrEqual(1)
        ->and(count($renderer->items($body)))->toBeBetween(3, 5)
        ->and($renderer->unknownPlaceholders($body))->toBe([])
        ->and($body)->not->toContain('version:');
})->with(fn () => collect(TermsPreset::cases())->crossJoin(Locale::cases())->all());

test('terms renderer fills placeholders, strips raw html, and flags invalid bodies', function () {
    $renderer = app(TermsRenderer::class);

    $rendered = $renderer->render(
        "# Rules\n\nWelcome to {{property_name}}.\n\n<script>alert(1)</script>\n\n- [ ] Leave by {{check_out_time}}.",
        ['property_name' => 'Palm Stay', 'check_out_time' => '12:00 PM'],
    );

    expect($rendered['html'])->toContain('Welcome to Palm Stay.')
        ->and($rendered['html'])->not->toContain('<script>')
        ->and($rendered['html'])->not->toContain('Leave by')
        ->and($rendered['items'])->toBe([['position' => 0, 'text' => 'Leave by 12:00 PM.']]);

    $tooManyChecks = implode("\n", array_map(static fn (int $i): string => "- [ ] Item {$i}", range(1, 11)));
    expect($renderer->bodyErrors('Hello {{unknown_token}}', TermsDocumentKind::RegistrationTerms))->not->toBeEmpty()
        ->and($renderer->bodyErrors($tooManyChecks, TermsDocumentKind::RegistrationTerms))->not->toBeEmpty();
});

test('default document uniqueness is enforced by PostgreSQL partial unique index', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    app(SeedRegistrationTerms::class)($property);

    // Repeat seeding is idempotent
    app(SeedRegistrationTerms::class)($property);
    expect(TermsDocument::query()->where('property_id', $property->id)->where('is_default', true)->count())->toBe(1);

    // Second default of same kind is rejected by DB
    expect(fn () => TermsDocument::factory()->for($property)->asDefault()->create([
        'kind' => TermsDocumentKind::RegistrationTerms,
        'name' => 'Second Default',
    ]))->toThrow(QueryException::class);
});

test('published versions allocate sequentially and are immutable at model and database level', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(SeedRegistrationTerms::class)($property);

    $document = TermsDocument::query()->where('property_id', $property->id)->where('is_default', true)->firstOrFail();
    $v1 = $document->versions()->forLocale(Locale::English)->firstOrFail();

    // Identical body publishes nothing
    expect(app(PublishRegistrationTerms::class)($document, Locale::English, $owner, $v1->body))->toBeNull();

    $v2 = app(PublishRegistrationTerms::class)($document, Locale::English, $owner, "# Updated\n\n- [ ] I agree.");
    $v3 = app(PublishRegistrationTerms::class)($document, Locale::English, $owner, "# Updated again\n\n- [ ] I agree.");

    expect($v2?->version)->toBe(2)
        ->and($v3?->version)->toBe(3);

    // Model refuses update
    expect(fn () => $v1->update(['body' => 'Tampered']))->toThrow(LogicException::class);

    // PostgreSQL trigger also refuses raw SQL update
    expect(fn () => DB::table('registration_card_terms')->where('id', $v1->id)->update(['body' => 'Tampered']))
        ->toThrow(QueryException::class);
});

test('default and referenced terms documents cannot be deleted while unreferenced ones can', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(SeedRegistrationTerms::class)($property);

    $default = TermsDocument::query()->where('property_id', $property->id)->where('is_default', true)->firstOrFail();
    expect(app(DeleteTermsDocument::class)($default, $owner))->toBeFalse();

    $custom = app(CreateTermsDocument::class)($property, $owner, TermsDocumentKind::RegistrationTerms, 'Villa Terms', TermsPreset::Resort);
    $roomType = RoomType::factory()->for($property)->create(['terms_document_id' => $custom->id]);

    expect(app(DeleteTermsDocument::class)($custom, $owner))->toBeFalse();

    $roomType->update(['terms_document_id' => null]);

    expect(app(DeleteTermsDocument::class)($custom, $owner))->toBeTrue()
        ->and(TermsDocument::query()->find($custom->id))->toBeNull();
});

test('terms routes enforce permissions, property isolation, malformed IDs, and fixed query counts', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $ownerA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $frontDeskA = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::FrontDesk);
    app(SeedRegistrationTerms::class)($propertyA);
    app(SeedRegistrationTerms::class)($propertyB);

    $docA = TermsDocument::query()->where('property_id', $propertyA->id)->firstOrFail();
    $docB = TermsDocument::query()->where('property_id', $propertyB->id)->firstOrFail();

    // Unauthorized staff gets 403
    $this->actingAs($frontDeskA)
        ->get(route('property.settings.registration-card.terms', $propertyA))
        ->assertForbidden();

    // Foreign termsDocument returns 404
    $this->actingAs($ownerA)
        ->get(route('property.settings.registration-card.terms.documents.edit', [$propertyA, $docB]))
        ->assertNotFound();

    // Malformed & oversized IDs return 404, never 500
    $this->actingAs($ownerA)
        ->get("/p/{$propertyA->code}/settings/registration-card/terms/documents/abc")
        ->assertNotFound();
    $this->actingAs($ownerA)
        ->get("/p/{$propertyA->code}/settings/registration-card/terms/documents/99999999999999999999")
        ->assertNotFound();

    // Array where scalar expected returns validation error, never 500
    $this->actingAs($ownerA)
        ->post(route('property.settings.registration-card.terms.documents.store', $propertyA), [
            'name' => ['array-not-string'],
            'preset' => 'invalid_preset',
        ])
        ->assertSessionHasErrors(['name', 'preset']);

    // Preset apply + version publish via HTTP
    $this->actingAs($ownerA)
        ->post(route('property.settings.registration-card.terms.versions.store', [$propertyA, $docA]), [
            'locale' => Locale::English->value,
            'body' => "# Custom Terms\n\nWelcome to {{property_name}}.\n\n- [ ] I agree.",
        ])
        ->assertRedirect(route('property.settings.registration-card.terms.documents.edit', [$propertyA, $docA, 'locale' => 'en']));

    $this->actingAs($ownerA)
        ->post(route('property.settings.registration-card.terms.preset.apply', [$propertyA, $docA]), [
            'locale' => Locale::English->value,
        ])
        ->assertRedirect(route('property.settings.registration-card.terms.documents.edit', [$propertyA, $docA, 'locale' => 'en']));

    expect(app(ApplyTermsPreset::class)($docA, Locale::English, $ownerA))->toBeNull();

    // Fixed query count on terms index with 1 vs 8 documents. Warm up once, then
    // flush Pennant's in-memory cache so each count looks like a fresh request.
    $this->actingAs($ownerA)->get(route('property.settings.registration-card.terms', $propertyA))->assertOk();
    Feature::flushCache();
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->actingAs($ownerA)
        ->get(route('property.settings.registration-card.terms', $propertyA))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'terms')->has('termsDocuments', 1));
    $queriesOne = count(DB::getQueryLog());

    for ($i = 1; $i <= 7; $i++) {
        app(CreateTermsDocument::class)($propertyA, $ownerA, TermsDocumentKind::RegistrationTerms, "Terms {$i}", TermsPreset::StandardHotel);
    }

    Feature::flushCache();
    DB::flushQueryLog();
    $this->actingAs($ownerA)
        ->get(route('property.settings.registration-card.terms', $propertyA))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'terms')->has('termsDocuments', 8));
    $queriesEight = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queriesEight)->toBe($queriesOne);
});

test('sync permissions grants newly added registration permissions to existing properties without resetting custom edits', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $managerRole = Role::query()
        ->where('property_id', $property->id)
        ->where('default_role', DefaultRoleEnum::Manager->value)
        ->firstOrFail();

    // Simulate owner removing a permission from Manager role before a new permission is introduced
    $ratesManage = Permission::query()->where('name', PermissionEnum::RatesManage->value)->firstOrFail();
    $managerRole->permissions()->detach($ratesManage->id);

    // Simulate registration-card.manage-terms not existing yet
    Permission::query()->where('name', PermissionEnum::RegistrationCardManageTerms->value)->delete();

    app(SyncPermissions::class)();

    $managerRole->refresh();
    $names = $managerRole->permissions()->pluck('name')->all();

    expect($names)->toContain(PermissionEnum::RegistrationCardManageTerms->value)
        ->and($names)->not->toContain(PermissionEnum::RatesManage->value);
});
