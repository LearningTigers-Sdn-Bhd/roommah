<?php

declare(strict_types=1);

use Tests\Support\TransportationTestHelper;

test('a transport id too long for the database answers 404', function (string $method, string $path): void {
    ['property' => $property, 'staff' => $staff] = TransportationTestHelper::world();

    $this->actingAs($staff)
        ->call($method, "/p/{$property->code}/".str_replace('{id}', '99999999999999999999', $path))
        ->assertNotFound();
})->with([
    'boat trip' => ['PATCH', 'boats/trips/{id}'],
    'boat run' => ['PUT', 'boats/runs/{id}'],
    'transfer' => ['PUT', 'transfers/{id}/assign'],
    'road leg' => ['PATCH', 'transfers/legs/{id}'],
    'van job update' => ['PUT', 'transfers/jobs/{id}'],
    'van job delete' => ['DELETE', 'transfers/jobs/{id}'],
    'van job done' => ['PATCH', 'transfers/jobs/{id}/done'],
]);
