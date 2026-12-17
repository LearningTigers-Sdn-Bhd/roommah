<?php

declare(strict_types=1);

use App\Models\Channels\OtaChannel;
use App\Models\Channels\PropertyOtaAccount;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

it('takes a private owner login to the admin queue, audits reveals and protects processed entries', function (): void {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $other = PropertyTestHelper::createProperty();
    $channel = OtaChannel::factory()->create(['is_active' => true, 'is_other' => false]);
    $data = ['channel' => $channel->id, 'listing' => 'H123', 'username' => Str::random(), 'password' => Str::random()];
    $this->actingAs($owner)->postJson(route('property.onboarding.ota-accounts.store', $property), $data)->assertOk();
    $row = PropertyOtaAccount::query()->where('property_id', $property->id)->firstOrFail();
    expect($row->getRawOriginal('password'))->not->toBe($data['password']);
    $this->get(route('property.onboarding.show', [$property, 'review']))->assertOk()->assertDontSee($data['password'])->assertInertia(fn (Assert $page) => $page->where('ota.accounts.0.listing', 'H123'));
    $args = [$property, $row->id];
    $reveal = route('admin.properties.ota-accounts.reveal', $args);
    $version = ['revision' => 1];
    $this->postJson($reveal, $version)->assertNotFound();
    $this->actingAs(User::factory()->admin()->create())->postJson($reveal, $version)->assertForbidden();
    $this->actingAs($admin)->get(route('admin.properties.ota-checklist', $property))->assertOk()->assertDontSee($data['password'])->assertDontSee($data['username']);
    $this->postJson(route('admin.properties.ota-accounts.reveal', [$other, $row->id]), $version)->assertNotFound();
    $this->postJson($reveal, $version)->assertOk()->assertJsonPath('password', $data['password']);
    $log = Activity::query()->where('event', 'ota_account.reveal')->firstOrFail();
    expect($log->property_id)->toBe($property->id)->and($log->toJson())->not->toContain($data['password']);
    $this->putJson(route('admin.properties.ota-accounts.process', $args), $version)->assertOk();
    expect($row->refresh()->processed_at)->not->toBeNull();
    $this->actingAs($owner)->deleteJson(route('property.onboarding.ota-accounts.destroy', $args), ['revision' => 2])->assertForbidden();
    $this->actingAs($admin)->putJson(route('admin.properties.ota-accounts.update', $args), $version + $data)->assertConflict();
    $this->putJson(route('admin.properties.ota-accounts.update', $args), ['channel' => $channel->id, 'listing' => 'H234', 'revision' => 2, 'clear' => true])->assertOk();
    expect($row->refresh()->processed_at)->toBeNull()->and($row->password)->toBeNull();
    $this->deleteJson(route('admin.properties.ota-accounts.destroy', $args), ['revision' => 3])->assertOk();
    $this->assertModelMissing($row);
});
