<?php

declare(strict_types=1);

namespace App\Providers;

use App\Integrations\Channex\ChannexDriver;
use App\Integrations\MillionSend\MillionSendTransport;
use App\Models\BusinessDates\BusinessDate;
use App\Models\BusinessDates\DocumentSequence;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Catalogues\TransactionCodeVersion;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioManualBatch;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Guests\GuestNote;
use App\Models\Guests\Tag;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditException;
use App\Models\NightAudit\NightAuditStep;
use App\Models\Payments\Payment;
use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use App\Models\Platform\PlatformSetting;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Property\PropertyGroup;
use App\Models\Property\PropertyLicence;
use App\Models\Property\PropertySetting;
use App\Models\Rates\Rate;
use App\Models\Rates\RateHourPrice;
use App\Models\Rates\RateOccupancyPrice;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanArrivalWeekday;
use App\Models\Rates\RatePlanChildPrice;
use App\Models\Rates\RatePlanStayDiscount;
use App\Models\Reservations\BookingSource;
use App\Models\Reservations\MarketSegment;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationRemark;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitChild;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\Reservations\ReservationView;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomType;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Notifications\PropertyDatabaseChannel;
use App\Services\Availability\Contracts\HoldSource;
use App\Services\Availability\Contracts\OccupancySource;
use App\Services\Availability\NullHoldSource;
use App\Services\Channels\ChannelArchiveGuard;
use App\Services\Channels\ChannelManagerDriver;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Guests\Contracts\GuestMergeRepoint;
use App\Services\Guests\Contracts\GuestPrivacyGuard;
use App\Services\Notifications\MailActorResolver;
use App\Services\Notifications\MailSendTracker;
use App\Services\Rates\Contracts\RatePlanArchiveGuard;
use App\Services\Reservations\ReservationGuestMergeRepoint;
use App\Services\Reservations\ReservationGuestPrivacyGuard;
use App\Services\Reservations\ReservationOccupancySource;
use App\Services\Reservations\ReservationStayLedgerRepository;
use App\Services\Rooms\Contracts\RoomTypeArchiveGuard;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Log\Context\Repository as ContextRepository;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Pennant\Feature;
use Psr\EventDispatcher\EventDispatcherInterface;

final class AppServiceProvider extends ServiceProvider
{
    private const array MORPH_MAP = [
        'user' => User::class,
        'amenity' => Amenity::class,
        'amenity_category' => AmenityCategory::class,
        'platform_setting' => PlatformSetting::class,
        'property' => Property::class,
        'property_group' => PropertyGroup::class,
        'property_setting' => PropertySetting::class,
        'property_age_group' => PropertyAgeGroup::class,
        'property_licence' => PropertyLicence::class,
        'property_membership' => PropertyMembership::class,
        'role' => Role::class,
        'staff_invitation' => StaffInvitation::class,
        'business_date' => BusinessDate::class,
        'document_sequence' => DocumentSequence::class,
        'charge_item' => ChargeItem::class,
        'discount' => Discount::class,
        'payment_method' => PaymentMethod::class,
        'property_bank_account' => PropertyBankAccount::class,
        'room_revenue_policy' => RoomRevenuePolicy::class,
        'bed' => Bed::class,
        'rate' => Rate::class,
        'rate_hour_price' => RateHourPrice::class,
        'rate_occupancy_price' => RateOccupancyPrice::class,
        'rate_plan' => RatePlan::class,
        'rate_plan_arrival_weekday' => RatePlanArrivalWeekday::class,
        'rate_plan_child_price' => RatePlanChildPrice::class,
        'rate_plan_stay_discount' => RatePlanStayDiscount::class,
        'room' => Room::class,
        'room_block' => RoomBlock::class,
        'room_group' => RoomGroup::class,
        'room_type' => RoomType::class,
        'room_revenue_policy_step' => RoomRevenuePolicyStep::class,
        'tax' => Tax::class,
        'transaction_code' => TransactionCode::class,
        'transaction_code_version' => TransactionCodeVersion::class,
        'guest' => Guest::class,
        'guest_identity_document' => GuestIdentityDocument::class,
        'guest_note' => GuestNote::class,
        'tag' => Tag::class,
        'company' => Company::class,
        'booking_source' => BookingSource::class,
        'market_segment' => MarketSegment::class,
        'reservation' => Reservation::class,
        'reservation_remark' => ReservationRemark::class,
        'reservation_view' => ReservationView::class,
        'reservation_unit' => ReservationUnit::class,
        'reservation_unit_child' => ReservationUnitChild::class,
        'unit_night' => UnitNight::class,
        'unit_guest' => UnitGuest::class,
        'unit_add_on' => UnitAddOn::class,
        'unit_day_use' => UnitDayUse::class,
        'reservation_unit_tax_waiver' => ReservationUnitTaxWaiver::class,
        'folio' => Folio::class,
        'folio_line' => FolioLine::class,
        'folio_manual_batch' => FolioManualBatch::class,
        'folio_routing_rule' => FolioRoutingRule::class,
        'payment' => Payment::class,
        'night_audit' => NightAudit::class,
        'night_audit_step' => NightAuditStep::class,
        'night_audit_exception' => NightAuditException::class,
    ];

    public function register(): void
    {
        $this->app->bind(DatabaseChannel::class, PropertyDatabaseChannel::class);
        $this->app->singleton(MailSendTracker::class);
        $this->app->bind(OccupancySource::class, ReservationOccupancySource::class);
        $this->app->bind(HoldSource::class, NullHoldSource::class);
        $this->app->bind(ChannelManagerDriver::class, ChannexDriver::class);
        $this->app->bind(RatePlanArchiveGuard::class, ChannelArchiveGuard::class);
        $this->app->bind(RoomTypeArchiveGuard::class, ChannelArchiveGuard::class);
        $this->app->bind(StayLedgerRepository::class, ReservationStayLedgerRepository::class);
        $this->app->bind(GuestPrivacyGuard::class, ReservationGuestPrivacyGuard::class);
        $this->app->bind(GuestMergeRepoint::class, ReservationGuestMergeRepoint::class);
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configureMailers();
        $this->configureMailContext();
        $this->configureLocalMailbox();
        $this->configurePennant();
        $this->configureRoutePatterns();
    }

    private function configureMailContext(): void
    {
        Context::dehydrating(function (ContextRepository $context): void {
            if (! $context->hasHidden(MailActorResolver::CONTEXT_KEY)) {
                $context->addHidden(
                    MailActorResolver::CONTEXT_KEY,
                    $this->app->make(MailActorResolver::class)->fromRequest(),
                );
            }
        });
    }

    private function configureLocalMailbox(): void
    {
        if (! $this->app->isLocal() || ! config('mailbox.enabled') || config('mailbox.store.driver') !== 'sqlite') {
            return;
        }

        $migrationsPath = base_path('vendor/redberry/mailbox-for-laravel/database/migrations');

        if (! is_dir($migrationsPath)) {
            return;
        }

        $dbPath = (string) config('database.connections.mailbox.database', storage_path('app/mailbox/mailbox.sqlite'));

        if ($dbPath === '' || $dbPath === ':memory:' || file_exists($dbPath)) {
            return;
        }

        File::ensureDirectoryExists(dirname($dbPath));
        File::put($dbPath, '');

        Artisan::call('migrate', [
            '--path' => $migrationsPath,
            '--realpath' => true,
            '--database' => (string) config('mailbox.store.database.connection', 'mailbox'),
            '--force' => true,
        ]);
    }

    private function configureMailers(): void
    {
        Mail::extend('millionsend', fn (): MillionSendTransport => new MillionSendTransport(
            baseUrl: (string) config('services.millionsend.base_url', ''),
            apiKey: (string) config('services.millionsend.api_key', ''),
            requireHttps: ! $this->app->environment(['local', 'testing']),
            dispatcher: new class implements EventDispatcherInterface
            {
                public function dispatch(object $event): object
                {
                    Event::dispatch($event);

                    return $event;
                }
            },
        ));
    }

    /**
     * Anything but a number in an id answers 404, not a PostgreSQL error.
     */
    private function configureRoutePatterns(): void
    {
        Route::patterns([
            ...array_fill_keys(['addOn', 'amenity', 'amenityCategory', 'bankAccount', 'batch', 'bed', 'chargeItem', 'connection', 'discount', 'document', 'folio', 'guest', 'guestId', 'line', 'mailEvent', 'media', 'ota', 'payment', 'paymentMethod', 'propertyGroup', 'photo', 'ratePlan', 'ratePlanMapping', 'reservation', 'reservationView', 'room', 'roomBlock', 'roomGroup', 'roomType', 'roomTypeMapping', 'rule', 'staffInvitation', 'tax', 'transactionCode', 'unit', 'user'], '[0-9]{1,18}'),
            'notification' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}',
        ]);
    }

    private function configurePennant(): void
    {
        Feature::resolveScopeUsing(static function (): ?Property {
            $property = request()->route('property');

            return $property instanceof Property ? $property : null;
        });
    }

    private function configureGates(): void
    {
        Gate::define('admin', fn (User $user): Response => $user->isPlatformAdmin()
            ? Response::allow()
            : Response::denyAsNotFound(),
        );
    }

    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        Markdown::withSecuredEncoding();
        Model::shouldBeStrict(! app()->isProduction());
        Relation::enforceMorphMap(self::MORPH_MAP);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
