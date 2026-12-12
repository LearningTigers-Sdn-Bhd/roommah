<?php

declare(strict_types=1);

use App\Enums\Guests\GuestMatchReason;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Services\Guests\GuestMatcher;
use Tests\Support\PropertyTestHelper;

/**
 * @param  list<array{guest: Guest, reasons: list<GuestMatchReason>}>  $matches
 * @return list<string>
 */
function matchedNames(array $matches): array
{
    return array_map(static fn (array $match): string => $match['guest']->full_name, $matches);
}

/**
 * @param  array{guest: Guest, reasons: list<GuestMatchReason>}  $match
 * @return list<string>
 */
function reasonValues(array $match): array
{
    return array_map(static fn (GuestMatchReason $reason): string => $reason->value, $match['reasons']);
}

test('a shared family email suggests a match without blocking saving two separate profiles', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $parent = Guest::factory()->for($property)->create([
        'full_name' => 'Aisyah Rahman',
        'email' => 'Family@Example.com',
        'phone' => null,
    ]);

    $this->actingAs($owner)
        ->postJson(route('guests.matches', $property->code), [
            'name' => 'Farah Rahman',
            'email' => ' family@example.com ',
        ])
        ->assertOk()
        ->assertJsonCount(1, 'matches')
        ->assertJsonPath('matches.0.id', $parent->id)
        ->assertJsonPath('matches.0.reasons', ['Same email'])
        ->assertJsonPath('matches.0.isStrong', true);

    // Saving the family member still succeeds and keeps two distinct profiles
    $this->post(route('guests.store', $property->code), [
        'full_name' => 'Farah Rahman',
        'email' => 'family@example.com',
    ])->assertRedirect();

    expect(Guest::query()->where('property_id', $property->id)->whereNull('merged_into_id')->count())->toBe(2);
});

test('weak name-only matches rank behind strong phone, email, and name-plus-birth-date matches', function () {
    $property = PropertyTestHelper::createProperty();
    Guest::factory()->for($property)->create(['full_name' => 'Tan Wei Ming', 'date_of_birth' => '1985-06-15', 'phone' => null, 'email' => null]);
    Guest::factory()->for($property)->create(['full_name' => 'Wei Ming Tan', 'date_of_birth' => '1990-01-01', 'phone' => null, 'email' => null]);
    Guest::factory()->for($property)->create(['full_name' => 'Zed Phone', 'phone' => '+60123456789', 'email' => null]);

    $matches = app(GuestMatcher::class)->find(
        property: $property,
        name: 'Tan Wei Ming',
        phone: '012-345 6789',
        dateOfBirth: '1985-06-15',
    );

    expect(matchedNames($matches))->toBe(['Tan Wei Ming', 'Zed Phone', 'Wei Ming Tan'])
        ->and(reasonValues($matches[0]))->toBe(['name_and_birth_date'])
        ->and(reasonValues($matches[1]))->toBe(['phone'])
        ->and(reasonValues($matches[2]))->toBe(['name'])
        ->and(GuestMatchReason::Name->isStrong())->toBeFalse()
        ->and(GuestMatchReason::NameAndBirthDate->isStrong())->toBeTrue();
});

test('matches cap at ten results and exclude edited, merged, anonymized, and foreign guests while keeping blacklisted guests', function () {
    $property = PropertyTestHelper::createProperty();
    $otherProperty = PropertyTestHelper::createProperty();

    $survivor = Guest::factory()->for($property)->create(['phone' => null, 'email' => null]);
    Guest::factory()->for($property)->create(['phone' => '+60123456789', 'merged_into_id' => $survivor->id]);
    Guest::factory()->for($property)->anonymized()->create(['full_name' => 'Archived User #1']);
    Guest::factory()->for($otherProperty)->create(['phone' => '+60123456789']);
    $blacklisted = Guest::factory()->for($property)->blacklisted()->create(['full_name' => 'AA Blacklisted', 'phone' => '+60123456789', 'email' => null]);

    for ($i = 1; $i <= 11; $i++) {
        Guest::factory()->for($property)->create([
            'full_name' => sprintf('Guest %02d', $i),
            'phone' => '+60123456789',
            'email' => null,
        ]);
    }

    $matcher = app(GuestMatcher::class);
    $matches = $matcher->find($property, phone: '+60123456789');

    expect($matches)->toHaveCount(GuestMatcher::LIMIT)
        ->and($matches[0]['guest']->is($blacklisted))->toBeTrue();

    $excluded = $matcher->find($property, phone: '+60123456789', excludeGuestId: $blacklisted->id);
    expect($excluded)->toHaveCount(GuestMatcher::LIMIT)
        ->and(collect($excluded)->pluck('guest.id')->all())->not->toContain($blacklisted->id);
});

test('callers without document permission receive neither ID-match reasons nor ID-only matches', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $holder = Guest::factory()->for($property)->create(['full_name' => 'ID Holder', 'phone' => null, 'email' => null]);
    GuestIdentityDocument::factory()->for($holder)->create(['number' => 'A12345678']);

    $both = Guest::factory()->for($property)->create(['full_name' => 'Phone And ID', 'phone' => '+60123456789', 'email' => null]);
    GuestIdentityDocument::factory()->for($both)->create(['number' => 'A12345678']);

    $url = route('guests.matches', $property->code);

    // Owner has guests.view-documents: sees both matches and ID reason
    $this->actingAs($owner)
        ->postJson($url, ['phone' => '012-345 6789', 'id_numbers' => ['a1234-5678']])
        ->assertOk()
        ->assertJsonCount(2, 'matches')
        ->assertJsonPath('matches.0.id', $both->id)
        ->assertJsonPath('matches.0.reasons', ['Same phone', 'Same ID number'])
        ->assertJsonPath('matches.1.id', $holder->id)
        ->assertJsonPath('matches.1.reasons', ['Same ID number']);

    // Finance lacks guests.view-documents: ID-only holder is hidden, and `both` has only phone reason
    $this->actingAs($finance)
        ->postJson($url, ['phone' => '012-345 6789', 'id_numbers' => ['a1234-5678']])
        ->assertOk()
        ->assertJsonCount(1, 'matches')
        ->assertJsonPath('matches.0.id', $both->id)
        ->assertJsonPath('matches.0.reasons', ['Same phone']);

    $this->postJson($url, ['id_numbers' => ['a1234-5678']])
        ->assertOk()
        ->assertJsonCount(0, 'matches');

    // Housekeeping lacks guests.view
    $this->actingAs($housekeeping)
        ->postJson($url, ['phone' => '012-345 6789'])
        ->assertForbidden();

    // Malformed payloads return 422, never 500
    $this->actingAs($owner)
        ->postJson($url, ['name' => ['array-not-string'], 'exclude_guest_id' => '99999999999999999999'])
        ->assertUnprocessable();
});
