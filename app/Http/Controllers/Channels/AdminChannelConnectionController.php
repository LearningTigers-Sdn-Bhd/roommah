<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\ConnectChannel;
use App\Actions\Channels\SaveChannelMapping;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\SaveChannelMappingRequest;
use App\Http\Requests\Channels\StoreChannelConnectionRequest;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\OtaChannel;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\ChannelAccess;
use App\Services\Channels\ChannelConnectForm;
use App\Services\Channels\ChannelConnectionChecker;
use App\Services\Channels\ChannelManagerDriver;
use App\Services\Channels\ChannelMappingRows;
use App\Services\Channels\ChannelOtaCatalogueLoader;
use App\Services\Property\PropertyNavigation;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The connect and map steps of one OTA: the adapter fields, then the OTA's rooms and rates with a Roommah plan chosen
 * for each line.
 */
final class AdminChannelConnectionController extends Controller
{
    public function __construct(private ChannelAccess $access) {}

    public function create(
        Property $property,
        OtaChannel $ota,
        ChannelManagerDriver $driver,
        ChannelConnectForm $form,
        PropertyNavigation $navigation,
    ): Response|RedirectResponse {
        if (! $ota->isConnectable()) {
            Toast::error(__(':channel cannot be connected from here.', ['channel' => $ota->name]));

            return to_route('admin.properties.channels.show', ['property' => $property->code]);
        }

        if ($this->access->forProperty($property) === null) {
            Toast::error(__('Sync the property to Channex first.'));

            return to_route('admin.properties.channels.show', ['property' => $property->code]);
        }

        try {
            $adapter = $driver->adapter((string) $ota->channex_code);
        } catch (ChannexRetryLater|ChannexRequestFailed) {
            Toast::error(__('Channex did not describe :channel. Try again in a minute.', ['channel' => $ota->name]));

            return to_route('admin.properties.channels.show', ['property' => $property->code]);
        }

        return Inertia::render('admin/properties/channels/connect', [
            'propertyNav' => $navigation->for($property),
            'propertyCode' => $property->code,
            'ota' => ['id' => $ota->id, 'name' => $ota->name],
            'fields' => $form->fields($adapter),
            'values' => [],
        ]);
    }

    public function test(
        StoreChannelConnectionRequest $request,
        Property $property,
        OtaChannel $ota,
        ChannelConnectionChecker $checker,
    ): JsonResponse {
        $result = $checker($ota, $request->settings())->result;

        return response()->json(['ok' => $result->ok, 'message' => $result->message]);
    }

    public function store(
        StoreChannelConnectionRequest $request,
        Property $property,
        OtaChannel $ota,
        ConnectChannel $connect,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $channelProperty = $this->access->forProperty($property);

        if ($channelProperty === null) {
            Toast::error(__('Sync the property to Channex first.'));

            return to_route('admin.properties.channels.show', ['property' => $property->code]);
        }

        $result = $connect($actor, $channelProperty, $ota, $request->settings());

        if (! $result->ok) {
            Toast::error($result->message);

            return back();
        }

        Toast::success($result->message);
        $connection = $channelProperty->connections()->where('ota_channel_id', $ota->id)->first();

        return $connection === null
            ? to_route('admin.properties.channels.show', ['property' => $property->code])
            : to_route('admin.properties.channels.mapping', [
                'property' => $property->code,
                'connection' => $connection->id,
            ]);
    }

    public function mapping(
        Property $property,
        ChannelConnection $connection,
        ChannelOtaCatalogueLoader $loader,
        ChannelMappingRows $mappingRows,
        ChannelManagerDriver $driver,
        PropertyNavigation $navigation,
    ): Response|RedirectResponse {
        $this->access->connection($property, $connection);
        $connection->loadMissing('otaChannel', 'channelProperty.property');
        $catalogue = $loader($connection);

        if (! $catalogue->result->ok) {
            Toast::error($catalogue->result->message);

            return to_route('admin.properties.channels.show', ['property' => $property->code]);
        }

        try {
            $adapter = $driver->adapter((string) $connection->otaChannel->channex_code);
        } catch (ChannexRetryLater|ChannexRequestFailed) {
            Toast::error(__('Channex did not describe :channel. Try again in a minute.', ['channel' => $connection->otaChannel->name]));

            return to_route('admin.properties.channels.show', ['property' => $property->code]);
        }

        return Inertia::render('admin/properties/channels/map', [
            'propertyNav' => $navigation->for($property),
            'propertyCode' => $property->code,
            'connection' => [
                'id' => $connection->id,
                'otaName' => $connection->otaChannel->name,
                'status' => $connection->status->value,
                'hotelId' => $connection->hotelId(),
                'unmappedRatePlanId' => $connection->unmapped_rate_plan_id === null ? null : (string) $connection->unmapped_rate_plan_id,
            ],
            'rows' => $mappingRows->forConnection($connection, $catalogue->rooms),
            'options' => $mappingRows->options($connection),
            'rateParams' => array_keys($adapter['rate_params'] ?? []),
            'rateTypes' => $adapter['rate_params']['type']['options'] ?? [],
            'unmappedRatePlans' => $connection->channelProperty->ratePlanMappings()
                ->with('ratePlan')
                ->get()
                ->map(static fn ($mapping): array => ['value' => (string) $mapping->rate_plan_id, 'label' => $mapping->ratePlan->name])
                ->values()
                ->all(),
        ]);
    }

    public function saveMapping(
        SaveChannelMappingRequest $request,
        Property $property,
        ChannelConnection $connection,
        SaveChannelMapping $save,
    ): RedirectResponse {
        $this->access->connection($property, $connection);
        /** @var User $actor */
        $actor = $request->user();
        $result = $save($actor, $connection, $request->lines());

        $result->ok ? Toast::success($result->message) : Toast::error($result->message);

        return to_route('admin.properties.channels.mapping', [
            'property' => $property->code,
            'connection' => $connection->id,
        ]);
    }
}
