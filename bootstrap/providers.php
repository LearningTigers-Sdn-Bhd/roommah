<?php

use App\Providers\AiAssistantServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\AuthorizationServiceProvider;
use App\Providers\BookingEngineServiceProvider;
use App\Providers\ChannelServiceProvider;
use App\Providers\CityLedgerServiceProvider;
use App\Providers\DoorLockServiceProvider;
use App\Providers\FacilitiesServiceProvider;
use App\Providers\FolioServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\FrontDeskServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\NightAuditServiceProvider;
use App\Providers\OwnersServiceProvider;
use App\Providers\PackagesServiceProvider;
use App\Providers\RateLimitingServiceProvider;
use App\Providers\ReportServiceProvider;
use App\Providers\ReservationsServiceProvider;
use App\Providers\StayOperationsServiceProvider;
use App\Providers\TransportationServiceProvider;
use App\Providers\TypeScriptTransformerServiceProvider;

return [
    AppServiceProvider::class,
    AuthorizationServiceProvider::class,
    FacilitiesServiceProvider::class,
    AiAssistantServiceProvider::class,
    BookingEngineServiceProvider::class,
    ChannelServiceProvider::class,
    DoorLockServiceProvider::class,
    FolioServiceProvider::class,
    CityLedgerServiceProvider::class,
    FortifyServiceProvider::class,
    FrontDeskServiceProvider::class,
    ReservationsServiceProvider::class,
    HorizonServiceProvider::class,
    NightAuditServiceProvider::class,
    OwnersServiceProvider::class,
    RateLimitingServiceProvider::class,
    ReportServiceProvider::class,
    StayOperationsServiceProvider::class,
    TransportationServiceProvider::class,
    PackagesServiceProvider::class,
    TypeScriptTransformerServiceProvider::class,
];
