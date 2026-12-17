<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Property\PropertyStatus;
use App\Models\Channels\OtaChannel;
use App\Models\Channels\PropertyOtaAccount;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageOtaAccount
{
    /**
     * @param  array<string,mixed>  $data
     * @return array<string,string|null>
     */
    public function __invoke(Property $property, User $actor, bool $admin, string $operation, ?int $account, array $data): array
    {
        return DB::transaction(function () use ($property, $actor, $admin, $operation, $account, $data): array {
            $current = Property::query()->lockForUpdate()->findOrFail($property->id);
            abort_unless($admin || $current->status === PropertyStatus::Onboarding, 403);
            $row = $account === null ? new PropertyOtaAccount(['property_id' => $property->id]) :
                PropertyOtaAccount::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($account);
            abort_unless($admin || $row->processed_at === null, 403);
            abort_if($account !== null && $row->revision !== (int) $data['revision'], 409, __('This account changed. Refresh the page and try again.'));
            $result = [];
            switch ($operation) {
                case 'store':
                case 'update':
                    $channel = OtaChannel::query()->where('is_active', true)->findOrFail((int) $data['channel']);
                    if ($channel->is_other && empty($data['custom'])) {
                        throw ValidationException::withMessages(['custom' => __('Enter the booking site name.')]);
                    }
                    $custom = $channel->is_other ? $data['custom'] : null;
                    if ($account !== null && ($channel->id !== $row->ota_channel_id || $row->custom_name !== $custom || ($data['clear'] ?? false))) {
                        $row->username = null;
                        $row->password = null;
                    }
                    $row->ota_channel_id = $channel->id;
                    $row->custom_name = $custom;
                    $row->listing_id = $data['listing'] ?? null;
                    if (isset($data['username'],$data['password'])) {
                        $row->username = $data['username'];
                        $row->password = $data['password'];
                    }
                    if (! $row->isDirty()) {
                        return [];
                    }
                    $row->processed_at = null;
                    $row->revision = $account === null ? 1 : $row->revision + 1;
                    $row->save();
                    break;
                case 'destroy':
                    $row->delete();
                    break;
                case 'process':
                    abort_unless($admin, 403);
                    if ($row->processed_at !== null) {
                        return [];
                    }
                    $row->processed_at = now();
                    $row->revision++;
                    $row->save();
                    break;
                case 'reveal':
                    abort_unless($admin && $actor->two_factor_confirmed_at !== null, 403, __('Enable two-factor authentication to view logins.'));
                    $result = ['username' => $row->username, 'password' => $row->password];
                    break;
                default:
                    abort(404);
            }
            activity()->performedOn($property)->causedBy($actor)->event('ota_account.'.$operation)
                ->withProperties(['account_id' => $row->id, 'channel_id' => $row->ota_channel_id])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('OTA account '.$operation);

            return $result;
        });
    }
}
