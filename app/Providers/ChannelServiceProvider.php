<?php

declare(strict_types=1);

namespace App\Providers;

use App\Integrations\Channex\ChannexDriver;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelOtaMapping;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Channels\OtaChannel;
use App\Services\Channels\ChannelArchiveGuard;
use App\Services\Channels\ChannelManagerDriver;
use App\Services\Rates\Contracts\RatePlanArchiveGuard;
use App\Services\Rooms\Contracts\RoomTypeArchiveGuard;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ChannelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ChannelManagerDriver::class, ChannexDriver::class);
        $this->app->bind(RatePlanArchiveGuard::class, ChannelArchiveGuard::class);
        $this->app->bind(RoomTypeArchiveGuard::class, ChannelArchiveGuard::class);
    }

    public function boot(): void
    {
        Relation::morphMap([
            'ota_channel' => OtaChannel::class,
            'channel_property' => ChannelProperty::class,
            'channel_connection' => ChannelConnection::class,
            'channel_room_type_mapping' => ChannelRoomTypeMapping::class,
            'channel_rate_plan_mapping' => ChannelRatePlanMapping::class,
            'channel_ota_mapping' => ChannelOtaMapping::class,
            'channel_ari_change' => ChannelAriChange::class,
            'channel_booking_revision' => ChannelBookingRevision::class,
            'channel_alert' => ChannelAlert::class,
        ]);

        Route::patterns(array_fill_keys(
            ['alert', 'connection', 'ota', 'ratePlanMapping', 'revision', 'roomTypeMapping'],
            '[0-9]{1,18}',
        ));
    }
}
