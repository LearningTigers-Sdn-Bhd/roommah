<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Transportation\RunJobType;
use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportMode;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\TransportVehicle;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper as Transport;

function vanJobsUrl(Property $property): string
{
    return "/p/{$property->code}/transfers/jobs";
}

/** @return array{date: string, job_type: string, leaves_at: string} */
function vanJobInput(): array
{
    return ['date' => '2026-10-20', 'job_type' => 'diesel', 'leaves_at' => '08:30'];
}

test('van jobs store road details, keep their date on edit and replace driver and guide', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-20']);
    $vehicle = TransportVehicle::factory()->for($property)->create();
    [$driver, $guide] = TransportCrewMember::factory()->for($property)->count(2)->create()->all();
    $url = vanJobsUrl($property);

    $this->actingAs($staff)->post($url, [...vanJobInput(), 'vehicle_id' => $vehicle->id,
        'driver_id' => $driver->id, 'guide_id' => $guide->id, 'note' => 'Depot', 'done' => true, 'direction' => 'in',
    ])->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Van job added.');

    $job = TransportRun::query()->where('property_id', $property->id)->sole();
    expect($job->mode)->toBe(TransportMode::Road)
        ->and($job->kind)->toBe(RunKind::Job)
        ->and($job->job_type)->toBe(RunJobType::Diesel)
        ->and($job->date->toDateString())->toBe('2026-10-20')
        ->and($job->leaves_at)->toBe('08:30:00')
        ->and($job->vehicle_id)->toBe($vehicle->id)
        ->and($job->note)->toBe('Depot')
        ->and($job->direction)->toBeNull()
        ->and($job->arrives_at)->toBeNull()
        ->and($job->transport_departure_id)->toBeNull()
        ->and($job->done_at)->toBeNull();
    $this->assertDatabaseHas('transport_run_crew', ['transport_run_id' => $job->id, 'transport_crew_id' => $driver->id, 'property_id' => $property->id, 'in_charge' => true]);
    $this->assertDatabaseHas('transport_run_crew', ['transport_run_id' => $job->id, 'transport_crew_id' => $guide->id, 'property_id' => $property->id, 'in_charge' => false]);

    $this->put("{$url}/{$job->id}", ['date' => '2026-10-23', 'job_type' => 'supplies', 'leaves_at' => '11:15', 'driver_id' => $guide->id])
        ->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Van job saved.');

    $job->refresh();
    expect($job->date->toDateString())->toBe('2026-10-20')
        ->and($job->job_type)->toBe(RunJobType::Supplies)
        ->and($job->leaves_at)->toBe('11:15:00')
        ->and($job->vehicle_id)->toBeNull()
        ->and($job->note)->toBeNull()
        ->and($job->crew()->sole()->id)->toBe($guide->id);
    $this->assertDatabaseHas('transport_run_crew', ['transport_run_id' => $job->id, 'transport_crew_id' => $guide->id, 'in_charge' => true]);

    $changes = Activity::query()->where('property_id', $property->id)->where('event', 'van_job.saved')->orderBy('id')->get();
    expect($changes->pluck('properties.added')->all())->toBe([true, false])
        ->and($changes->pluck('properties.transport_run_id')->all())->toBe([$job->id, $job->id])
        ->and($changes->pluck('causer_id')->all())->toBe([$staff->id, $staff->id]);
});

test('only the explicit done endpoint can reopen completed jobs before editing or deletion', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    $this->freezeTime();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-20']);
    $job = TransportRun::factory()->job()->for($property)->create(['mode' => TransportMode::Road]);
    $driver = TransportCrewMember::factory()->for($property)->create();
    $job->crew()->attach($driver, ['property_id' => $property->id, 'in_charge' => true]);
    $url = vanJobsUrl($property).'/'.$job->id;

    $this->actingAs($staff)->patchJson("{$url}/done", [])->assertUnprocessable()->assertJsonValidationErrors('done');
    $this->patch("{$url}/done", ['done' => true])->assertRedirect();
    $job->refresh();
    expect($job->done_at?->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($job->done_by)->toBe($staff->id);

    $this->travel(1)->minute();
    $this->patch("{$url}/done", ['done' => true])->assertRedirect();
    $this->putJson($url, [...vanJobInput(), 'done' => false])->assertUnprocessable()->assertJsonPath('error.code', 'job_done');
    $this->deleteJson($url)->assertUnprocessable()->assertJsonPath('error.code', 'job_done');
    expect($job->fresh()?->done_at?->equalTo($job->done_at))->toBeTrue()
        ->and($job->fresh()?->job_type)->toBe(RunJobType::Supplies);

    $this->patch("{$url}/done", ['done' => false])->assertRedirect();
    expect($job->refresh()->done_at)->toBeNull()->and($job->done_by)->toBeNull();
    $this->delete($url)->assertSessionHas('inertia.flash_data.toast.message', 'Van job deleted.');
    $this->assertModelMissing($job);
    $this->assertDatabaseMissing('transport_run_crew', ['transport_run_id' => $job->id]);
    expect(Activity::query()->where('property_id', $property->id)->whereIn('event', ['van_job.done', 'van_job.undone', 'van_job.deleted'])->orderBy('id')->pluck('event')->all())
        ->toBe(['van_job.done', 'van_job.undone', 'van_job.deleted']);
});

test('past jobs cannot be created changed or deleted but can be marked done', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    $this->travelTo(now()->setDate(2026, 10, 19));
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-21']);
    $job = TransportRun::factory()->job()->for($property)->create(['mode' => TransportMode::Road]);
    $url = vanJobsUrl($property);

    $this->actingAs($staff)->postJson($url, vanJobInput())->assertUnprocessable()->assertJsonPath('error.code', 'date_closed');
    $this->putJson("{$url}/{$job->id}", [...vanJobInput(), 'date' => '2026-10-22'])->assertUnprocessable()->assertJsonPath('error.code', 'date_closed');
    $this->deleteJson("{$url}/{$job->id}")->assertUnprocessable()->assertJsonPath('error.code', 'date_closed');
    $this->patch("{$url}/{$job->id}/done", ['done' => true])->assertRedirect();

    expect($job->refresh()->done_by)->toBe($staff->id)
        ->and($job->job_type)->toBe(RunJobType::Supplies);
    expect(TransportRun::query()->where('property_id', $property->id)->count())->toBe(1);
});

test('van jobs require an available local road vehicle and distinct available local crew', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    $other = Property::factory()->create();
    $wrongMode = TransportVehicle::factory()->boat()->for($property)->create();
    $inactiveVan = TransportVehicle::factory()->for($property)->create(['active' => false]);
    $foreignVan = TransportVehicle::factory()->for($other)->create();
    $foreignCrew = TransportCrewMember::factory()->for($other)->create();
    $inactiveCrew = TransportCrewMember::factory()->for($property)->create(['active' => false]);
    $deletedCrew = TransportCrewMember::factory()->for($property)->create();
    $deletedCrew->delete();
    $driver = TransportCrewMember::factory()->for($property)->create();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-20']);
    $url = vanJobsUrl($property);

    $this->actingAs($staff)->postJson($url, [...vanJobInput(), 'job_type' => 'other'])
        ->assertUnprocessable()->assertJsonPath('errors.note.0', 'Say what the job is.');
    $this->postJson($url, [...vanJobInput(), 'vehicle_id' => $wrongMode->id,
        'driver_id' => $foreignCrew->id, 'guide_id' => $inactiveCrew->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['vehicle_id', 'driver_id', 'guide_id']);
    $this->postJson($url, [...vanJobInput(), 'vehicle_id' => $inactiveVan->id, 'driver_id' => $inactiveCrew->id, 'guide_id' => $foreignCrew->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['vehicle_id', 'driver_id', 'guide_id']);
    $this->postJson($url, [...vanJobInput(), 'vehicle_id' => $foreignVan->id, 'driver_id' => $deletedCrew->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['vehicle_id', 'driver_id']);
    $this->postJson($url, [...vanJobInput(), 'driver_id' => $driver->id, 'guide_id' => (string) $driver->id])
        ->assertUnprocessable()->assertJsonPath('errors.guide_id.0', 'Pick a different guide from the driver.');
    $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['date', 'job_type', 'leaves_at']);
    expect(TransportRun::query()->where('property_id', $property->id)->exists())->toBeFalse();
});

test('van job mutations hide boat jobs, guest runs and other properties jobs', function () {
    ['property' => $property, 'staff' => $staff] = Transport::world();
    $other = Property::factory()->create();
    $boatJob = TransportRun::factory()->job()->for($property)->create();
    $guestRun = TransportRun::factory()->for($property)->create(['mode' => TransportMode::Road]);
    $foreignJob = TransportRun::factory()->job()->for($other)->create(['mode' => TransportMode::Road]);

    $this->actingAs($staff);
    foreach ([$boatJob, $guestRun, $foreignJob] as $run) {
        $url = vanJobsUrl($property).'/'.$run->id;
        $this->putJson($url, [])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $this->patchJson("{$url}/done", ['done' => true])->assertNotFound();
        $this->assertModelExists($run);
        expect($run->refresh()->done_at)->toBeNull();
    }
});

test('van job endpoints require reservation management permission and enabled road transport', function () {
    ['property' => $property] = Transport::world();
    $viewer = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $job = TransportRun::factory()->job()->for($property)->create(['mode' => TransportMode::Road]);
    $url = vanJobsUrl($property);

    $this->postJson($url, vanJobInput())->assertUnauthorized();
    $this->actingAs($viewer)->postJson($url, vanJobInput())->assertForbidden();
    $this->putJson("{$url}/{$job->id}", vanJobInput())->assertForbidden();
    $this->deleteJson("{$url}/{$job->id}")->assertForbidden();
    $this->patchJson("{$url}/{$job->id}/done", ['done' => true])->assertForbidden();

    ['property' => $boatProperty, 'staff' => $boatStaff] = Transport::world([TransportMode::Boat]);
    $this->actingAs($boatStaff)->postJson(vanJobsUrl($boatProperty), vanJobInput())->assertNotFound();
});
