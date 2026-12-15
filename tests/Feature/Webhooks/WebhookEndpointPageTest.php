<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Webhooks\WebhookEvent;
use App\Integrations\Webhooks\HostResolver;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeHostResolver;
use Tests\Support\PropertyTestHelper;

test('webhook settings page exposes a new secret only once and never leaks stored secrets', function (): void {
    $resolver = new FakeHostResolver;
    $resolver->answers = ['hooks.example.test' => ['93.184.216.34']];
    app()->instance(HostResolver::class, $resolver);

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $this->actingAs($owner)
        ->post(route('settings.webhooks.store', $property), [
            'name' => 'PMS Sync',
            'url' => 'https://hooks.example.test/roommah',
            'events' => [WebhookEvent::subscribable()[0]->value],
        ])
        ->assertRedirect(route('settings.webhooks.index', $property));

    // First load after creation shows the flashed secret once.
    $this->actingAs($owner)
        ->get(route('settings.webhooks.index', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/webhooks/index')
            ->where('webhookSecret', fn ($value): bool => is_string($value) && $value !== '')
            ->missing('endpoints.0.secret')
            ->missing('endpoints.0.signing_secret'),
        );

    // Subsequent load does not expose the stored secret.
    $this->actingAs($owner)
        ->get(route('settings.webhooks.index', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/webhooks/index')
            ->where('webhookSecret', null),
        );
});
