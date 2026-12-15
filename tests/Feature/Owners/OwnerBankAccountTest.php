<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Owners\UnitOwnerBankAccount;
use App\Models\Platform\Activity;
use Illuminate\Support\Facades\DB;
use Tests\Support\OwnersTestHelper;
use Tests\Support\PropertyTestHelper;

function bankUrl(string $code, int|string $owner): string
{
    return '/p/'.$code.'/settings/unit-owners/'.$owner.'/bank';
}

/**
 * @return array<string, string>
 */
function bankPayload(string $number = '5123456789012'): array
{
    return ['bank_name' => 'Maybank', 'account_name' => 'Aisha Rahman', 'account_number' => $number, 'swift_code' => 'MBBEMYKL'];
}

test('the account number is encrypted at rest and decrypts through the model', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload())->assertRedirect();

    $raw = (string) DB::table('unit_owner_bank_accounts')->value('account_number');
    expect($raw)->not->toContain('5123456789012')->and($raw)->not->toBe('')
        ->and(UnitOwnerBankAccount::query()->sole()->account_number)->toBe('5123456789012')
        ->and(UnitOwnerBankAccount::query()->sole()->masked())->toBe('••••9012');
});

test('the full number never reaches serialization, the activity log or a listing', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload('9988776655443'))->assertRedirect();
    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload('1122334455667'))->assertRedirect();

    expect(UnitOwnerBankAccount::query()->sole()->toJson())->not->toContain('1122334455667');
    expect(json_encode(Activity::query()->get()->toArray()))->not->toContain('9988776655443')->not->toContain('1122334455667');
    expect($this->actingAs($staff)->get('/p/'.$property->code.'/settings/unit-owners')->getContent())->not->toContain('1122334455667');
});

test('saving the same bank details again changes and logs nothing', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload());
    $before = Activity::query()->count();

    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload())->assertRedirect();

    expect(Activity::query()->count())->toBe($before)
        ->and(Activity::query()->where('event', 'unit-owner.bank-account-changed')->count())->toBe(1);
});

test('spaces in the number are dropped and malformed numbers are refused', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload('5123 4567 8901'))->assertSessionHasNoErrors();
    expect(UnitOwnerBankAccount::query()->sole()->account_number)->toBe('512345678901');

    foreach (['12', '<script>alert(1)</script>', str_repeat('9', 40)] as $bad) {
        $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload($bad))->assertSessionHasErrors('account_number');
    }

    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), [...bankPayload(), 'swift_code' => 'BAD'])->assertSessionHasErrors('swift_code');
    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), ['account_number' => ['x']])->assertSessionHasErrors(['bank_name', 'account_number']);
});

test('a refused form does not keep the account number in the session', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), [...bankPayload(), 'swift_code' => 'BAD'])
        ->assertSessionHasErrors('swift_code')
        ->assertSessionHas('_old_input.bank_name', 'Maybank')
        ->assertSessionMissing('_old_input.account_number');
});

test('settings permission is required and another property answers 404', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    $foreign = OwnersTestHelper::owner(OwnersTestHelper::world()['property']);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($housekeeper)->put(bankUrl($property->code, $owner->id), bankPayload())->assertForbidden();
    $this->actingAs($staff)->put(bankUrl($property->code, $foreign->id), bankPayload())->assertNotFound();
    expect(UnitOwnerBankAccount::query()->count())->toBe(0);
});

test('one account per owner and an archived owner cannot change it', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload('1111111111'));
    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload('2222222222'));
    expect(UnitOwnerBankAccount::query()->count())->toBe(1)->and(UnitOwnerBankAccount::query()->sole()->account_number)->toBe('2222222222');

    $owner->forceFill(['archived_at' => now()])->save();
    $this->actingAs($staff)->put(bankUrl($property->code, $owner->id), bankPayload('3333333333'));
    expect(UnitOwnerBankAccount::query()->sole()->account_number)->toBe('2222222222');
});
