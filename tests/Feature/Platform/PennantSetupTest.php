<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Laravel\Pennant\Feature;

test('pennant database store and features table work on postgresql', function () {
    expect(Schema::hasTable('features'))->toBeTrue()
        ->and(config('pennant.default'))->toBe('database');

    Feature::define('phase-01-smoke', fn (): bool => false);

    expect(Feature::for(null)->active('phase-01-smoke'))->toBeFalse();

    Feature::for(null)->activate('phase-01-smoke');

    expect(Feature::for(null)->active('phase-01-smoke'))->toBeTrue();

    $this->assertDatabaseHas('features', [
        'name' => 'phase-01-smoke',
        'value' => 'true',
    ]);
});
