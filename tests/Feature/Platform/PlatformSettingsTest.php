<?php

declare(strict_types=1);

use App\Enums\Platform\MediaDisk;
use App\Models\User;
use App\Services\Platform\PlatformSettings;
use Inertia\Testing\AssertableInertia;

test('platform admin with two-factor can view and update platform settings', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/settings/edit')
            ->where('settings.requireGoLiveApproval', false)
            ->where('settings.mediaDisk', 'local')
            ->where('settings.r2Configured', false),
        );

    // Seed cache before update to verify cache invalidation.
    expect(app(PlatformSettings::class)->current()->require_go_live_approval)->toBeFalse();

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), [
            'require_go_live_approval' => true,
            'media_disk' => 'local',
        ])
        ->assertRedirect(route('admin.settings.edit'));

    expect(app(PlatformSettings::class)->current()->require_go_live_approval)->toBeTrue()
        ->and(app(PlatformSettings::class)->current()->media_disk)->toBe(MediaDisk::Local);
});

test('unconfigured r2 disk is rejected and configured r2 disk is accepted', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), [
            'media_disk' => 'r2',
        ])
        ->assertSessionHasErrors('media_disk');

    config([
        'filesystems.disks.r2' => [
            'driver' => 's3',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'bucket' => 'roommah-media',
            'endpoint' => 'https://example.r2.cloudflarestorage.com',
        ],
    ]);

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), [
            'media_disk' => 'r2',
        ])
        ->assertRedirect(route('admin.settings.edit'));

    expect(app(PlatformSettings::class)->current()->media_disk)->toBe(MediaDisk::R2);
});
