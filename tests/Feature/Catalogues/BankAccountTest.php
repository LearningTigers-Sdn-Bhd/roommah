<?php

declare(strict_types=1);

use App\Actions\Catalogues\ReorderBankAccounts;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Platform\Activity;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function bankAccountPayload(PropertyBankAccount $account, array $overrides = []): array
{
    return [
        'bank_name' => $account->bank_name,
        'account_name' => $account->account_name,
        'account_number' => $account->account_number,
        'swift_code' => $account->swift_code,
        'active' => $account->active,
        ...$overrides,
    ];
}

test('bank account routes need settings permission and scope accounts to the property', function () {
    $property = PropertyTestHelper::createProperty();
    $foreign = PropertyTestHelper::createProperty();
    $foreignAccount = PropertyBankAccount::factory()->create(['property_id' => $foreign->id]);
    $owner = PropertyTestHelper::addStaff($property);
    $housekeeping = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($owner)
        ->get(route('catalogues.bank-accounts.index', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalogues/bank-accounts')
            ->has('accounts', 0));

    $this->actingAs($housekeeping)
        ->get(route('catalogues.bank-accounts.index', $property))
        ->assertForbidden();

    $this->actingAs($owner)
        ->put(route('catalogues.bank-accounts.update', [$property, $foreignAccount]), bankAccountPayload($foreignAccount))
        ->assertNotFound();
    $this->actingAs($owner)
        ->delete(route('catalogues.bank-accounts.destroy', [$property, $foreignAccount]))
        ->assertNotFound();
});

test('a bank account is added at the end of the available list and its number is masked in the log', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $existing = PropertyBankAccount::factory()->create(['property_id' => $property->id, 'position' => 1]);

    $this->actingAs($owner)->post(route('catalogues.bank-accounts.store', $property), [
        'bank_name' => ' Maybank ',
        'account_name' => ' Sand Bay Resort Sdn Bhd ',
        'account_number' => '5123 4567 8901',
        'swift_code' => 'mbbemykl',
        'active' => true,
    ])->assertRedirect(route('catalogues.bank-accounts.index', $property));

    $account = $property->bankAccounts()->where('bank_name', 'Maybank')->firstOrFail();
    expect($account->account_name)->toBe('Sand Bay Resort Sdn Bhd')
        ->and($account->swift_code)->toBe('MBBEMYKL')
        ->and($account->position)->toBeGreaterThan($existing->position)
        ->and($account->active)->toBeTrue();

    $activity = Activity::query()->where('event', 'bank_account.created')->firstOrFail();
    $properties = json_encode($activity->properties);
    expect($properties)->toContain('8901')
        ->and($properties)->not->toContain('5123 4567 8901')
        ->and($properties)->not->toContain('512345678901');
});

test('bank account numbers are unique after removing spaces and hyphens', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    PropertyBankAccount::factory()->create([
        'property_id' => $property->id,
        'account_number' => '5123 4567 8901',
    ]);

    $this->actingAs($owner)->postJson(route('catalogues.bank-accounts.store', $property), [
        'bank_name' => 'CIMB',
        'account_name' => 'Sand Bay',
        'account_number' => '5123-4567-8901',
        'swift_code' => null,
        'active' => true,
    ])->assertJsonValidationErrors('account_number');
});

test('swift codes are upper case and eight or eleven characters', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $payload = [
        'bank_name' => 'Maybank',
        'account_name' => 'Sand Bay',
        'account_number' => '1234567890',
        'active' => true,
    ];

    foreach (['MBBEMYK', 'MBBEMYKL1234'] as $swift) {
        $this->actingAs($owner)->postJson(route('catalogues.bank-accounts.store', $property), [
            ...$payload,
            'swift_code' => $swift,
        ])->assertJsonValidationErrors('swift_code');
    }

    $this->actingAs($owner)->post(route('catalogues.bank-accounts.store', $property), [
        ...$payload,
        'swift_code' => 'mbbemykl',
    ])->assertRedirect();
    $this->actingAs($owner)->post(route('catalogues.bank-accounts.store', $property), [
        ...$payload,
        'account_number' => '1234567891',
        'swift_code' => '',
    ])->assertRedirect();

    expect($property->bankAccounts()->where('swift_code', 'MBBEMYKL')->exists())->toBeTrue()
        ->and($property->bankAccounts()->whereNotNull('swift_code')->count())->toBe(1);
});

test('a reactivated bank account returns at the end and its number change is logged masked', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $first = PropertyBankAccount::factory()->create(['property_id' => $property->id, 'position' => 1]);
    $second = PropertyBankAccount::factory()->create(['property_id' => $property->id, 'position' => 2]);
    $account = PropertyBankAccount::factory()->create([
        'property_id' => $property->id,
        'position' => 3,
        'active' => false,
        'account_number' => '1111 2222 3333',
    ]);

    $this->actingAs($owner)->put(route('catalogues.bank-accounts.update', [$property, $account]), bankAccountPayload($account, [
        'active' => true,
        'account_number' => '9999 8888 7777',
    ]))->assertRedirect();

    expect($account->refresh()->position)->toBeGreaterThan($second->position);
    $activity = Activity::query()->where('event', 'bank_account.updated')->firstOrFail();
    $properties = $activity->properties;
    expect($properties['account_number']['before'])->toEndWith('3333')
        ->and($properties['account_number']['after'])->toEndWith('7777')
        ->and(json_encode($properties))->not->toContain('9999 8888 7777');

    $this->actingAs($owner)->put(route('catalogues.bank-accounts.update', [$property, $first]), bankAccountPayload($first))
        ->assertRedirect();
    expect(Activity::query()->where('event', 'bank_account.updated')->count())->toBe(1);
});

test('deleting a bank account soft deletes it and frees its number', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $account = PropertyBankAccount::factory()->create([
        'property_id' => $property->id,
        'account_number' => '5555 6666 7777',
    ]);

    $this->actingAs($owner)
        ->delete(route('catalogues.bank-accounts.destroy', [$property, $account]))
        ->assertRedirect();

    $this->assertSoftDeleted($account);
    expect(Activity::query()->where('event', 'bank_account.deleted')->firstOrFail()->properties['account_number_last_four'])->toBe('7777');

    $this->actingAs($owner)->post(route('catalogues.bank-accounts.store', $property), [
        'bank_name' => 'RHB',
        'account_name' => 'Sand Bay',
        'account_number' => '5555 6666 7777',
        'swift_code' => null,
        'active' => true,
    ])->assertRedirect();

    expect($property->bankAccounts()->where('account_number', '5555 6666 7777')->count())->toBe(1);
});

test('reorder accepts exactly the available bank accounts', function () {
    $property = PropertyTestHelper::createProperty();
    $actor = User::factory()->create();
    $first = PropertyBankAccount::factory()->create(['property_id' => $property->id, 'position' => 1]);
    $second = PropertyBankAccount::factory()->create(['property_id' => $property->id, 'position' => 2]);
    $archived = PropertyBankAccount::factory()->create(['property_id' => $property->id, 'position' => 3, 'active' => false]);
    $foreign = PropertyBankAccount::factory()->create();

    app(ReorderBankAccounts::class)($property, $actor, [$second->id, $first->id]);
    expect($second->refresh()->position)->toBe(1)
        ->and($first->refresh()->position)->toBe(2);

    foreach ([[$second->id], [$second->id, $first->id, $archived->id], [$second->id, $first->id, $foreign->id]] as $ids) {
        expect(fn () => app(ReorderBankAccounts::class)($property, $actor, $ids))
            ->toThrow(ActionRefused::class);
    }
});
