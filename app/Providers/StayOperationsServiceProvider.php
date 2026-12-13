<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\GuestRequests\GuestRequest;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Registration\RegistrationCardTerms;
use App\Models\Registration\TermsDocument;
use App\Models\Reservations\UnitGuest;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class StayOperationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::morphMap([
            'terms_document' => TermsDocument::class,
            'registration_card_terms' => RegistrationCardTerms::class,
            'registration_card_field_setting' => RegistrationCardFieldSetting::class,
            'registration_card' => RegistrationCard::class,
            'room_cleaning' => RoomCleaning::class,
            'guest_request' => GuestRequest::class,
        ]);

        Route::patterns([
            'termsDocument' => '[0-9]{1,18}',
            'registrationCard' => '[0-9]{1,18}',
            'unitGuest' => '[0-9]{1,18}',
            'roomCleaning' => '[0-9]{1,18}',
            'guestRequest' => '[0-9]{1,18}',
        ]);

        Route::bind('termsDocument', static function (string $value, RoutingRoute $route): TermsDocument {
            $property = self::resolveProperty($route);

            return TermsDocument::query()
                ->where('property_id', $property->id)
                ->findOrFail((int) $value);
        });

        Route::bind('registrationCard', static function (string $value, RoutingRoute $route): RegistrationCard {
            $property = self::resolveProperty($route);

            return RegistrationCard::query()
                ->where('property_id', $property->id)
                ->findOrFail((int) $value);
        });

        Route::bind('unitGuest', static function (string $value, RoutingRoute $route): UnitGuest {
            $property = self::resolveProperty($route);

            return UnitGuest::query()
                ->whereHas('reservationUnit', static fn ($query) => $query->where('property_id', $property->id))
                ->findOrFail((int) $value);
        });

        Route::bind('roomCleaning', static function (string $value, RoutingRoute $route): RoomCleaning {
            $property = self::resolveProperty($route);

            return RoomCleaning::query()
                ->where('property_id', $property->id)
                ->findOrFail((int) $value);
        });

        Route::bind('guestRequest', static function (string $value, RoutingRoute $route): GuestRequest {
            $property = self::resolveProperty($route);

            return GuestRequest::query()
                ->where('property_id', $property->id)
                ->findOrFail((int) $value);
        });
    }

    private static function resolveProperty(RoutingRoute $route): Property
    {
        $propertyParam = $route->parameter('property');
        $property = $propertyParam instanceof Property
            ? $propertyParam
            : (is_string($propertyParam) ? Property::query()->where('code', $propertyParam)->first() : null);

        abort_unless($property instanceof Property, 404);

        return $property;
    }
}
