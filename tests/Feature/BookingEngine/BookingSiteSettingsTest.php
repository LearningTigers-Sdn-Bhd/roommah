<?php

declare(strict_types=1);

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Enums\BookingEngine\SiteTemplateStatus;
use App\Enums\BookingEngine\SiteTemplateType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BookingEngine\NearbyPlace;
use App\Models\BookingEngine\PropertyFaq;
use App\Models\BookingEngine\PropertyNearbyPlace;
use App\Models\BookingEngine\SiteTemplate;
use Database\Seeders\SiteTemplateSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BookingEngine\BookingFixture;
use Tests\Support\PropertyTestHelper;

test('site settings require permission, respect property scope and hide foreign templates', function (): void {
    $setup = BookingFixture::make();
    $other = BookingFixture::make();
    $path = "/p/{$setup['property']->code}/settings/booking-website";
    $owner = PropertyTestHelper::addStaff($setup['property']);
    $staff = PropertyTestHelper::addStaff($setup['property'], DefaultRoleEnum::FrontDesk);
    $foreign = SiteTemplate::factory()->for($other['property'])->create(['type' => SiteTemplateType::Custom, 'status' => SiteTemplateStatus::Available]);

    $this->actingAs($staff)->getJson($path)->assertForbidden();
    $this->actingAs($owner)->getJson("/p/{$other['property']->code}/settings/booking-website")->assertNotFound();
    $this->putJson($path, ['site_template_id' => $foreign->id])->assertNotFound();
    $this->getJson($path.'/api')->assertNotFound();
    foreach (['abc', '99999999999999999999'] as $invalidId) {
        $this->putJson($path.'/rates/'.$invalidId, ['bookable' => true])->assertNotFound();
    }
});

test('the site settings page receives the mode, payment mode and publication state it displays', function (): void {
    $setup = BookingFixture::make(mode: 'api-only');
    $owner = PropertyTestHelper::addStaff($setup['property']);
    $path = "/p/{$setup['property']->code}/settings/booking-website";

    $this->actingAs($owner)->get($path)->assertInertia(fn (Assert $page) => $page
        ->component('settings/booking-website/general')
        ->where('site.mode', 'api-only')
        ->where('site.payment_mode', 'test')
        ->whereNot('site.published_at', null));

    foreach (['none', 'optional', 'required'] as $unknown) {
        $this->putJson($path.'/payment-mode', ['payment_mode' => $unknown])->assertUnprocessable();
    }
});

test('staff write property content atomically and can take an API-only site offline', function (): void {
    $setup = BookingFixture::make(mode: 'api-only');
    $other = BookingFixture::make();
    $foreign = PropertyFaq::factory()->for($other['property'])->create();
    $owner = PropertyTestHelper::addStaff($setup['property']);
    $path = "/p/{$setup['property']->code}/settings/booking-website";
    $api = "/api/booking/v1/properties/{$setup['property']->code}";
    $headers = ['Authorization' => 'Bearer '.$setup['token']];
    $faq = ['question' => 'Is parking free?', 'answer' => 'Yes.', 'active' => true];

    $this->actingAs($owner)->putJson($path.'/content', ['faqs' => [$faq, [...$faq, 'id' => $foreign->id]]])->assertNotFound();
    expect(PropertyFaq::query()->where('property_id', $setup['property']->id)->count())->toBe(0);
    $this->putJson($path.'/content', ['faqs' => [$faq], 'transport' => ['parking_notes' => 'Free parking']])->assertStatus(303)
        ->assertSessionHas('inertia.flash_data.toast.message', 'Website content saved.');
    $this->getJson($api, $headers)->assertOk()->assertJsonPath('faqs.0.question', $faq['question'])->assertJsonPath('transport.parking_notes', 'Free parking');
    $this->putJson($path.'/rates/'.$setup['plan']->id, ['bookable' => false])->assertUnprocessable();
    $this->putJson($path.'/publication', ['published' => false])->assertStatus(303)
        ->assertSessionHas('inertia.flash_data.toast.message', 'Booking website unpublished.');
    $this->getJson($api, $headers)->assertNotFound();
});

test('API-only settings rotate and revoke one scoped token and refuse unsafe redirects', function (): void {
    $setup = BookingFixture::make(mode: 'api-only');
    $property = $setup['property'];
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $owner = PropertyTestHelper::addStaff($property);
    $path = "/p/{$property->code}/settings/booking-website/api";
    $api = "/api/booking/v1/properties/{$property->code}";

    $this->actingAs($staff)->postJson($path.'/token')->assertForbidden();
    $this->actingAs($owner)->putJson($path.'/return-addresses', ['urls' => ['https://example.com/done#hold']])->assertUnprocessable();
    $this->putJson($path.'/return-addresses', ['urls' => ['https://example.com/done?hold=spoofed']])->assertUnprocessable();
    $this->putJson($path.'/return-addresses', ['urls' => ['https://example.com/done?lang=en']])->assertStatus(303);

    $token = $this->postJson($path.'/token')->assertCreated()->json('token');
    $this->getJson($api, ['Authorization' => 'Bearer '.$setup['token']])->assertUnauthorized();
    $this->getJson($api, ['Authorization' => 'Bearer '.$token])->assertOk();
    [, $hold] = paymentPlaceHold([...$setup, 'token' => $token]);
    $pay = ['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => 'api-pay'];
    $this->postJson("/api/booking/v1/holds/{$hold}/payment", ['return_url' => 'https://elsewhere.example/done'], $pay)
        ->assertUnprocessable()->assertJsonPath('error.code', 'return_url_not_allowed');
    $this->postJson("/api/booking/v1/holds/{$hold}/payment", ['return_url' => 'https://example.com/done?lang=en'], [...$pay, 'Idempotency-Key' => 'api-pay-ok'])->assertOk();
    $this->deleteJson($path.'/token')->assertStatus(303);
    $this->getJson($api, ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
});

test('only approved active property content is public and reference templates seed once', function (): void {
    $setup = BookingFixture::make();
    $other = BookingFixture::make();
    $this->seed(SiteTemplateSeeder::class);
    $this->seed(SiteTemplateSeeder::class);
    $approved = NearbyPlace::factory()->create(['status' => NearbyPlaceStatus::Approved]);
    $pending = NearbyPlace::factory()->create(['status' => NearbyPlaceStatus::Pending]);
    PropertyNearbyPlace::factory()->for($setup['property'])->for($approved, 'place')->create(['display_name' => 'Public place', 'active' => true]);
    PropertyNearbyPlace::factory()->for($setup['property'])->for($pending, 'place')->create(['active' => true]);
    PropertyFaq::factory()->for($setup['property'])->create(['question' => 'Public question', 'active' => true]);
    PropertyFaq::factory()->for($setup['property'])->create(['active' => false]);
    PropertyFaq::factory()->for($other['property'])->create(['active' => true]);

    $this->getJson("/api/booking/v1/properties/{$setup['property']->code}", ['Authorization' => 'Bearer '.$setup['token']])
        ->assertOk()->assertJsonCount(1, 'nearby_places')->assertJsonPath('nearby_places.0.name', 'Public place')
        ->assertJsonCount(1, 'faqs')->assertJsonPath('faqs.0.question', 'Public question');
    expect(SiteTemplate::query()->count())->toBe(2)
        ->and(SiteTemplate::query()->where('key', 'city-hotel')->sole()->slots()->count())->toBe(4);
});

test('microsite images are scoped to template slots and the property album', function (): void {
    Storage::fake('local');
    $setup = BookingFixture::make();
    $other = BookingFixture::make();
    $template = SiteTemplate::factory()->create(['status' => SiteTemplateStatus::Available]);
    $template->slots()->create(['key' => 'hero', 'label' => 'Hero', 'required' => true, 'position' => 0]);
    $setup['site']->update(['site_template_id' => $template->id]);
    $owner = PropertyTestHelper::addStaff($setup['property']);
    $foreign = $other['property']->addMedia(UploadedFile::fake()->image('foreign.png'))->toMediaCollection('photos');
    $url = "/p/{$setup['property']->code}/settings/booking-website/design/images/hero";

    $this->actingAs($owner)->postJson($url, ['media_id' => $foreign->id])->assertNotFound();
    $this->post($url, ['image' => UploadedFile::fake()->image('hero.png')])->assertStatus(303);

    expect($setup['site']->refresh()->getMedia('images')->sole()->getCustomProperty('slot'))->toBe('hero');
});
