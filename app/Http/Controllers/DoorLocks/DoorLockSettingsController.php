<?php

declare(strict_types=1);

namespace App\Http\Controllers\DoorLocks;

use App\Actions\DoorLocks\ConnectDoorLocks;
use App\Actions\DoorLocks\MapDoorLock;
use App\Actions\DoorLocks\RetryStayDoorLocks;
use App\Actions\DoorLocks\SetDoorLocksEnabled;
use App\Actions\DoorLocks\SyncDoorLocks;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\DoorLocks\ConnectDoorLocksRequest;
use App\Http\Requests\DoorLocks\MapDoorLockRequest;
use App\Http\Requests\DoorLocks\SetDoorLocksEnabledRequest;
use App\Integrations\Ttlock\TtlockFailure;
use App\Models\Property\Property;
use App\Services\DoorLocks\DoorLockSettingsPage;
use App\Support\Toast;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class DoorLockSettingsController extends Controller
{
    public function index(Property $property, DoorLockSettingsPage $page): Response
    {
        return Inertia::render('property/settings/door-locks', $page($property));
    }

    public function connect(ConnectDoorLocksRequest $request, Property $property, ConnectDoorLocks $connect): RedirectResponse
    {
        $this->providerOperation(fn () => $connect($property, $request->username(), $request->password()));
        Toast::success(__('TTLock account connected.'));

        return $this->settings($property);
    }

    public function sync(Property $property, SyncDoorLocks $sync): RedirectResponse
    {
        $count = $this->providerOperation(fn (): int => $sync($property));
        Toast::success(trans_choice('Synced :count TTLock lock.|Synced :count TTLock locks.', $count, ['count' => $count]));

        return $this->settings($property);
    }

    public function test(Property $property, SyncDoorLocks $sync): RedirectResponse
    {
        $this->providerOperation(fn () => $sync($property));
        Toast::success(__('TTLock connection works. Lock inventory refreshed.'));

        return $this->settings($property);
    }

    public function map(MapDoorLockRequest $request, Property $property, int $doorLock, MapDoorLock $map): RedirectResponse
    {
        $map($property, $doorLock, $request->roomId());
        Toast::success(__('Door lock room mapping saved.'));

        return $this->settings($property);
    }

    public function enabled(SetDoorLocksEnabledRequest $request, Property $property, SetDoorLocksEnabled $setEnabled): RedirectResponse
    {
        $enabled = $request->enabled();
        $setEnabled($property, $enabled);
        Toast::success($enabled ? __('Automatic door access enabled.') : __('Automatic door access disabled. Outstanding door PINs will be removed.'));

        return $this->settings($property);
    }

    public function retry(Property $property, int $reservation, int $unit, RetryStayDoorLocks $retry): RedirectResponse
    {
        $retry($property, $reservation, $unit);
        Toast::success(__('Door PIN retry queued.'));

        return back(fallback: route('property.settings.door-locks.index', $property));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    private function providerOperation(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (TtlockFailure $failure) {
            throw ActionRefused::because($failure->getMessage(), 'ttlock_failure');
        } catch (LockTimeoutException) {
            throw ActionRefused::because(__('Door lock settings are busy. Try again shortly.'), 'door_locks_busy');
        }
    }

    private function settings(Property $property): RedirectResponse
    {
        return to_route('property.settings.door-locks.index', $property);
    }
}
