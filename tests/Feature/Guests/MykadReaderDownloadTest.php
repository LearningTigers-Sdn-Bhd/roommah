<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\PropertyTestHelper;

it('sends signed-in staff to the reader installer', function () {
    $property = PropertyTestHelper::createProperty();
    $user = PropertyTestHelper::addStaff($property);
    config(['guests.mykad_reader_version' => '9.9.9']);

    $this->actingAs($user)
        ->get(route('guests.mykad-reader.download', [$property->code, 'mac']))
        ->assertRedirectContains('/v9.9.9/estatell-mykad-reader-v9.9.9.pkg');
});

it('refuses staff of another property', function () {
    $property = PropertyTestHelper::createProperty();

    $this->actingAs(User::factory()->create())
        ->get(route('guests.mykad-reader.download', [$property->code, 'windows']))
        ->assertNotFound();
});
