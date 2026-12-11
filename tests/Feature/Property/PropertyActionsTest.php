<?php

declare(strict_types=1);

use App\Actions\Property\ReactivateProperty;
use App\Actions\Property\SaveAgeGroups;
use App\Actions\Property\SavePropertyBusiness;
use App\Actions\Property\SeedPropertyDefaults;
use App\Actions\Property\SuspendProperty;
use App\Actions\Property\UpdatePropertyProfile;
use App\Actions\Property\UpdatePropertySettings;
use App\Enums\Property\Locale;
use App\Enums\Property\WeekendNights;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Property\PropertyLicence;
use App\Models\User;

test('seed property defaults is idempotent and preserves edits', function () {
    $property = Property::factory()->create();

    app(SeedPropertyDefaults::class)($property);
    $property->settings()->update(['currency' => 'SGD']);
    $property->ageGroups()->where('label', 'Infant')->update(['label' => 'Baby']);

    app(SeedPropertyDefaults::class)($property);

    $property->refresh();
    expect($property->settings?->currency)->toBe('SGD')
        ->and($property->ageGroups()->pluck('label')->all())->toBe(['Baby', 'Child']);
});

test('country, currency and time zone can change while onboarding and lock once live', function () {
    $actor = User::factory()->create();
    $property = Property::factory()->create();
    app(SeedPropertyDefaults::class)($property);

    app(UpdatePropertyProfile::class)($actor, $property, [
        'name' => 'Updated Resort',
        'country_code' => 'SG',
    ]);
    app(UpdatePropertySettings::class)($actor, $property, [
        'currency' => 'SGD',
        'time_zone' => 'Asia/Singapore',
        'default_locale' => Locale::Malay,
        'weekend_nights' => WeekendNights::SatSun,
    ]);

    expect($property->refresh()->country_code)->toBe('SG')
        ->and($property->settings?->currency)->toBe('SGD')
        ->and($property->settings?->time_zone)->toBe('Asia/Singapore');

    $live = Property::factory()->live()->create(['country_code' => 'MY']);
    app(SeedPropertyDefaults::class)($live);

    expect(fn () => app(UpdatePropertyProfile::class)($actor, $live, ['country_code' => 'SG']))
        ->toThrow(ActionRefused::class);

    expect(fn () => app(UpdatePropertySettings::class)($actor, $live, ['currency' => 'USD']))
        ->toThrow(ActionRefused::class);

    expect(fn () => app(UpdatePropertySettings::class)($actor, $live, ['time_zone' => 'UTC']))
        ->toThrow(ActionRefused::class);

    // Non-locked settings still save on a Live property.
    app(UpdatePropertySettings::class)($actor, $live, ['auto_assign_rooms' => false]);
    expect($live->settings()->firstOrFail()->auto_assign_rooms)->toBeFalse();
});

test('save property business replaces licences and refuses another property licence id', function () {
    $actor = User::factory()->create();
    $property = Property::factory()->create();
    $otherProperty = Property::factory()->create();
    $otherLicence = PropertyLicence::factory()->for($otherProperty)->create();

    app(SavePropertyBusiness::class)($actor, $property, [
        'legal_name' => 'Sandbay Sdn Bhd',
        'registration_number' => '202601001234',
        'tin' => 'C1234567890',
    ], [
        ['issuer' => 'DBKK', 'number' => 'L-001', 'expires_on' => '2027-12-31', 'show_on_documents' => true],
        ['issuer' => 'MOTAC', 'number' => 'M-002', 'expires_on' => null, 'show_on_documents' => false],
    ]);

    $licences = $property->licences()->get();
    expect($licences)->toHaveCount(2)
        ->and($licences[0]->issuer)->toBe('DBKK')
        ->and($licences[1]->position)->toBe(1);

    expect(fn () => app(SavePropertyBusiness::class)($actor, $property, [
        'legal_name' => 'Sandbay Sdn Bhd',
        'registration_number' => '202601001234',
        'tin' => 'C1234567890',
    ], [
        ['id' => $otherLicence->id, 'issuer' => 'Stolen', 'number' => 'X-1', 'expires_on' => null, 'show_on_documents' => false],
    ]))->toThrow(ActionRefused::class);
});

test('save age groups derives ranges, supports label swaps, and refuses foreign ids', function () {
    $actor = User::factory()->create();
    $property = Property::factory()->create();
    app(SeedPropertyDefaults::class)($property);
    [$infant, $child] = $property->ageGroups()->get()->all();

    // Swap labels in one save.
    app(SaveAgeGroups::class)($property, $actor, [
        ['id' => $infant->id, 'label' => 'Child', 'max_age' => 4],
        ['id' => $child->id, 'label' => 'Infant', 'max_age' => 12],
    ]);

    $saved = $property->ageGroups()->get();
    expect($saved[0]->label)->toBe('Child')
        ->and($saved[0]->min_age)->toBe(0)
        ->and($saved[0]->max_age)->toBe(4)
        ->and($saved[1]->label)->toBe('Infant')
        ->and($saved[1]->min_age)->toBe(5)
        ->and($saved[1]->max_age)->toBe(12);

    // Unchanged save creates no extra log.
    $countBefore = Activity::query()->where('property_id', $property->id)->where('event', 'age_groups.updated')->count();
    app(SaveAgeGroups::class)($property, $actor, [
        ['id' => $infant->id, 'label' => 'Child', 'max_age' => 4],
        ['id' => $child->id, 'label' => 'Infant', 'max_age' => 12],
    ]);
    expect(Activity::query()->where('property_id', $property->id)->where('event', 'age_groups.updated')->count())
        ->toBe($countBefore);

    // Foreign id is refused.
    $otherGroup = PropertyAgeGroup::factory()->create();
    expect(fn () => app(SaveAgeGroups::class)($property, $actor, [
        ['id' => $otherGroup->id, 'label' => 'Foreign', 'max_age' => 5],
    ]))->toThrow(ActionRefused::class);
});

test('suspend and reactivate refuse invalid status transitions', function () {
    $admin = User::factory()->admin()->create();
    $onboarding = Property::factory()->create();
    $suspended = Property::factory()->suspended()->create();

    expect(fn () => app(SuspendProperty::class)($admin, $suspended))->toThrow(ActionRefused::class);
    expect(fn () => app(ReactivateProperty::class)($admin, $onboarding))->toThrow(ActionRefused::class);
});
