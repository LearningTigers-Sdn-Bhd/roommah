<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\UpdatePlatformSettings;
use App\Data\Platform\PlatformSettingsData;
use App\Enums\Platform\MediaDisk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdatePlatformSettingsRequest;
use App\Services\Platform\PlatformSettings;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformSettingsController extends Controller
{
    public function edit(PlatformSettings $settings): Response
    {
        return Inertia::render('admin/settings/edit', [
            'settings' => PlatformSettingsData::fromModel($settings->current()),
        ]);
    }

    public function update(UpdatePlatformSettingsRequest $request, UpdatePlatformSettings $update): RedirectResponse
    {
        $validated = $request->validated();

        $update(
            requireGoLiveApproval: array_key_exists('require_go_live_approval', $validated)
                ? (bool) $validated['require_go_live_approval']
                : null,
            mediaDisk: isset($validated['media_disk'])
                ? MediaDisk::from((string) $validated['media_disk'])
                : null,
        );

        Toast::success(__('Platform settings saved.'));

        return to_route('admin.settings.edit');
    }
}
