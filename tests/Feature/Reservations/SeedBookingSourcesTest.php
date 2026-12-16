<?php

declare(strict_types=1);

use App\Actions\Property\CreateProperty;
use App\Actions\Reservations\SeedBookingSources;
use App\Enums\Property\PropertyType;
use App\Models\Reservations\BookingSource;
use App\Models\User;
use App\Services\Reservations\BookingSourceOptions;
use Tests\Support\PropertyTestHelper;

test('a new property can take direct, company and walk-in bookings', function () {
    $property = app(CreateProperty::class)(User::factory()->create(['is_admin' => true]), 'Seaside Inn', PropertyType::Hotel);
    $options = app(BookingSourceOptions::class);

    expect(array_column($options->forBooking($property), 'name'))->toBe(['Phone', 'WhatsApp', 'Email', 'Company / Travel agent'])
        ->and(array_column($options->forBooking($property, walkIn: true), 'name'))->toBe(['Walk-in']);
});

test('seeding again adds nothing and does not bring back a deleted source', function () {
    $property = PropertyTestHelper::createProperty();
    app(SeedBookingSources::class)($property);
    BookingSource::query()->where('property_id', $property->id)->where('name', 'Email')->sole()->delete();

    app(SeedBookingSources::class)($property);

    expect(BookingSource::query()->where('property_id', $property->id)->orderBy('sort_order')->pluck('name')->all())
        ->toBe(['Phone', 'WhatsApp', 'Company / Travel agent', 'Walk-in']);
});

test('the defaults command repairs a property that has no booking sources', function () {
    $property = PropertyTestHelper::createProperty();

    $this->artisan('catalogues:seed', ['property' => $property->code])->assertSuccessful();

    expect(BookingSource::query()->where('property_id', $property->id)->count())->toBe(5);
});
