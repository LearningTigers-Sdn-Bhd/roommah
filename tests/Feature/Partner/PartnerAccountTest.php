<?php

declare(strict_types=1);

use App\Enums\Platform\PartnerStatus;
use App\Models\Platform\Partner;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

function partnerAdmin(): User
{
    return User::factory()->admin()->withTwoFactor()->create();
}

/** @return array{Partner, string} The new partner and the password shown once. */
function addPartner(string $email = 'ops@andaman.test'): array
{
    $message = test()->actingAs(partnerAdmin())->postJson(route('admin.partners.store'), [
        'partner_name' => 'Andaman Stays', 'name' => 'Aina', 'email' => $email,
    ])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('message');
    preg_match('/Temporary password: (\S+)/', $message, $found);

    return [Partner::query()->whereRelation('user', 'email', $email)->sole(), $found[1]];
}

test('an admin sees the temporary password once and only its hash is kept', function (): void {
    [$partner, $password] = addPartner();
    $user = $partner->user;

    expect($partner->status)->toBe(PartnerStatus::Active)
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->initial_password_expires_at->isFuture())->toBeTrue();

    $this->get(route('admin.partners.index'))->assertOk()->assertDontSee($password);
});

test('a taken email adds nothing, one row or many', function (): void {
    addPartner();

    $this->postJson(route('admin.partners.store'), ['partner_name' => 'Two', 'name' => 'B', 'email' => 'OPS@andaman.test'])
        ->assertStatus(422);
    $this->postJson(route('admin.partners.bulk.store'), ['rows' => [
        ['partner_name' => 'New', 'name' => 'N', 'email' => 'new@andaman.test'],
        ['partner_name' => 'Old', 'name' => 'O', 'email' => 'ops@andaman.test'],
    ]])->assertStatus(422);

    expect(Partner::query()->count())->toBe(1);
});

test('bulk add creates every row and refuses a repeated email', function (): void {
    $this->actingAs(partnerAdmin());
    $row = ['partner_name' => 'A', 'name' => 'A', 'email' => 'a@x.test'];

    $this->postJson(route('admin.partners.bulk.store'), ['rows' => [$row, $row]])->assertJsonValidationErrors('rows.0.email');
    $this->postJson(route('admin.partners.bulk.store'), ['rows' => [$row, ['email' => 'b@x.test'] + $row]])
        ->assertOk()->assertSee(['a@x.test', 'b@x.test']);
});

test('an uploaded file becomes rows without saving anything', function (): void {
    $this->actingAs(partnerAdmin());
    $file = UploadedFile::fake()->createWithContent('partners.csv', "Partner name,User name,Email\nAndaman,Aina,AINA@x.test\n,,\n");

    $this->post(route('admin.partners.bulk.import'), ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()->assertExactJson(['rows' => [['partner_name' => 'Andaman', 'name' => 'Aina', 'email' => 'aina@x.test']]]);
    expect(Partner::query()->count())->toBe(0);
});

test('a reset replaces the password and ends the session that was open', function (): void {
    [$partner, $password] = addPartner();
    $user = $partner->user;
    $user->forceFill(['initial_password_expires_at' => null])->save();

    $this->postJson(route('admin.partners.passwords.reset', $partner))->assertOk()->assertSee($user->email);
    expect(Hash::check($password, $user->refresh()->password))->toBeFalse();

    $this->actingAs($user)->get(route('partner.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a reset is refused for a two-factor partner', function (): void {
    $partner = Partner::factory()->create(['status' => PartnerStatus::Active, 'user_id' => User::factory()->withTwoFactor()]);

    $this->actingAs(partnerAdmin())->postJson(route('admin.partners.passwords.reset', $partner))->assertStatus(422);
});
