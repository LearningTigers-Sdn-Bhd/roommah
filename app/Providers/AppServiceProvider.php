<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\BusinessDates\BusinessDate;
use App\Models\BusinessDates\DocumentSequence;
use App\Models\Platform\PlatformSetting;
use App\Models\Property\Property;
use App\Models\Property\PropertyAgeGroup;
use App\Models\Property\PropertyGroup;
use App\Models\Property\PropertyLicence;
use App\Models\Property\PropertySetting;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Notifications\PropertyDatabaseChannel;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Pennant\Feature;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DatabaseChannel::class, PropertyDatabaseChannel::class);
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configurePennant();
        $this->configureRoutePatterns();
    }

    /**
     * Anything but a number in an id answers 404, not a PostgreSQL error.
     */
    private function configureRoutePatterns(): void
    {
        Route::patterns([
            ...array_fill_keys(['media', 'propertyGroup', 'staffInvitation', 'user'], '[0-9]{1,18}'),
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

    /**
     * Configure default behaviors for production-ready applications.
     */
    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        Markdown::withSecuredEncoding();

        // Lazy loading, silently discarded attributes and missing attributes are
        // bugs here, but production must still serve the request.
        Model::shouldBeStrict(! app()->isProduction());

        // Class names never reach the database. Modules add their alias with
        // their first polymorphic relation.
        Relation::enforceMorphMap([
            'user' => User::class,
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
        ]);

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
