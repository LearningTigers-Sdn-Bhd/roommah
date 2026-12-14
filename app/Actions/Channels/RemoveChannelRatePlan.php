<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelAlertEvent;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelManagerDriver;

/**
 * Remove one rate plan pair from Channex, then forget its mapping. A plan an OTA still maps is refused by Channex, and
 * the refusal opens a Removal blocked alert so staff know why nothing changed.
 */
final class RemoveChannelRatePlan
{
    public function __construct(
        private ChannelManagerDriver $driver,
        private RecordChannelAlert $recordAlert,
    ) {}

    public function __invoke(User $admin, ChannelRatePlanMapping $mapping): ChannelActionResult
    {
        $mapping->loadMissing('channelProperty.property');

        if ($mapping->otaMappings()->exists()) {
            $this->blocked($mapping);

            return ChannelActionResult::failed(__('This rate plan is mapped on an OTA. Unmap it in Channex first.'));
        }

        try {
            $this->driver->removeRatePlan($mapping->external_rate_plan_id);
        } catch (ChannexRetryLater $exception) {
            return ChannelActionResult::failedForNow(__('Channex is busy or not reachable. Try again in a minute.'));
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status === 409) {
                $this->blocked($mapping);

                return ChannelActionResult::failed(__(':name is mapped on an OTA. Unmap it in Channex first.', ['name' => $mapping->ratePlan->name]));
            }

            return ChannelActionResult::failed(__('Channex refused to remove the rate plan (:status).', ['status' => $exception->status]));
        }

        $mapping->delete();

        activity()
            ->performedOn($mapping->channelProperty->property)
            ->causedBy($admin)
            ->event('channel.rate_plan_removed')
            ->withProperties(['rate_plan_id' => $mapping->rate_plan_id, 'room_type_id' => $mapping->room_type_id])
            ->log('Rate plan removed from Channex');

        return ChannelActionResult::ok(__('The rate plan was removed from Channex.'));
    }

    private function blocked(ChannelRatePlanMapping $mapping): void
    {
        ($this->recordAlert)($mapping->channelProperty, ChannelAlertEvent::RemovalBlocked, [
            'message' => __('The rate plan is mapped on an OTA and was not removed.'),
            'rate_plan_id' => $mapping->rate_plan_id,
        ]);
    }
}
