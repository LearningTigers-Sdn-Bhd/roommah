<?php

declare(strict_types=1);

use App\Actions\Platform\ReportIncident;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Platform\HealthController;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureBedsAreActive;
use App\Http\Middleware\EnsureBookingClientReach;
use App\Http\Middleware\EnsureBookingEngineIsActive;
use App\Http\Middleware\EnsureChannelManagerIsActive;
use App\Http\Middleware\EnsureCityLedgerScope;
use App\Http\Middleware\EnsureFacilitiesAreActive;
use App\Http\Middleware\EnsureMealsAreActive;
use App\Http\Middleware\EnsurePackagesAreActive;
use App\Http\Middleware\EnsurePropertyAccess;
use App\Http\Middleware\EnsurePropertyIsLive;
use App\Http\Middleware\EnsureTransportationIsActive;
use App\Http\Middleware\EnsureUnitOwnerAccess;
use App\Http\Middleware\EnsureUnitOwnersAreActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogoutDeactivatedUsers;
use App\Http\Middleware\ProtectSelfCheckInResponses;
use App\Http\Middleware\ReplayIdempotentRequest;
use App\Http\Middleware\RequireAdminTwoFactor;
use App\Http\Middleware\RestrictSupportSession;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleStayAccess;
use App\Http\Middleware\TrackOnboardingSettings;
use App\Http\Middleware\TrackSignInActivity;
use App\Http\Responses\ApiError;
use App\Support\Toast;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::get('/up', HealthController::class)->middleware('throttle:60,1,health')->name('health');
            Route::middleware('throttle:300,1,webhooks')->group(__DIR__.'/../routes/webhooks.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(ProtectSelfCheckInResponses::class);
        $middleware->prepend(SecurityHeaders::class);
        $middleware->encryptCookies(except: ['appearance', 'palette', 'sidebar_state']);

        $middleware->alias([
            'admin.2fa' => RequireAdminTwoFactor::class,
            'api.token' => AuthenticateApiToken::class,
            'api.booking.reach' => EnsureBookingClientReach::class,
            'api.idempotent' => ReplayIdempotentRequest::class,
            'booking.engine' => EnsureBookingEngineIsActive::class,
            'beds' => EnsureBedsAreActive::class,
            'channels' => EnsureChannelManagerIsActive::class,
            'meals' => EnsureMealsAreActive::class,
            'packages' => EnsurePackagesAreActive::class,
            'facilities' => EnsureFacilitiesAreActive::class,
            'transportation' => EnsureTransportationIsActive::class,
            'unit-owners' => EnsureUnitOwnersAreActive::class,
            'unit-owner' => EnsureUnitOwnerAccess::class,
            'property.access' => EnsurePropertyAccess::class,
            'property.live' => EnsurePropertyIsLive::class,
        ]);

        // Enforce order: auth -> bindings -> property access (404) -> live check -> permission (403).
        $middleware->appendToPriorityList(SubstituteBindings::class, EnsurePropertyAccess::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsurePropertyIsLive::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ThrottleStayAccess::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, EnsureUnitOwnerAccess::class);
        $middleware->appendToPriorityList(EnsurePropertyIsLive::class, EnsureCityLedgerScope::class);

        $middleware->web(append: [
            'throttle:public-web',
            LogoutDeactivatedUsers::class,
            TrackSignInActivity::class,
            HandleAppearance::class,
            RestrictSupportSession::class,
            HandleInertiaRequests::class,
            TrackOnboardingSettings::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([ActionRefused::class]);
        $exceptions->report(function (Throwable $error): ?bool {
            if (! app()->environment(['production', 'staging'])) {
                return null;
            }

            app(ReportIncident::class)($error);

            return false;
        });
        $exceptions->render(function (Throwable $error, Request $request): ?Response {
            if (! $request->is('up') || $error instanceof HttpExceptionInterface) {
                return null;
            }

            return response()->json(['ok' => false], 503);
        });
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'number', 'account_number', 'identity_number', 'pic_identity_number', 'id_numbers', 'guests', 'client_id', 'client_secret', 'certificate', 'private_key', 'openai_key']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ActionRefused $exception, Request $request): Response {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiError::response($exception->errorCode, $exception->getMessage(), $exception->status);
            }

            Toast::error($exception->getMessage());

            return redirect()->back();
        });

        $exceptions->render(fn (AuthenticationException $exception, Request $request) => $request->is('api/*')
            ? ApiError::response('unauthenticated', __('Sign in to continue.'), 401)
            : null);

        $exceptions->render(fn (AccessDeniedHttpException $exception, Request $request) => $request->is('api/*')
            ? ApiError::response('forbidden', __('You do not have permission to perform this action.'), 403)
            : null);

        $exceptions->render(fn (NotFoundHttpException $exception, Request $request) => $request->is('api/*')
            ? ApiError::response('not_found', __('The requested resource was not found.'), 404)
            : null);

        $exceptions->render(fn (ThrottleRequestsException $exception, Request $request) => $request->is('api/*')
            ? ApiError::response('rate_limited', __('Too many requests. Wait a moment and try again.'), 429, $exception->getHeaders())
            : null);

        $exceptions->render(fn (ValidationException $exception, Request $request) => $request->is('api/*')
            ? ApiError::response('invalid_fields', $exception->getMessage(), $exception->status, details: ['fields' => $exception->errors()])
            : null);

        $exceptions->render(fn (HttpExceptionInterface $exception, Request $request) => $request->is('api/*')
            ? ($exception->getStatusCode() >= 500
                ? ApiError::response('server_error', __('The server could not complete this request. Try again later.'), $exception->getStatusCode(), $exception->getHeaders())
                : ApiError::response('http_error', $exception->getMessage() ?: __('Request could not be completed.'), $exception->getStatusCode(), $exception->getHeaders()))
            : null);

        // HttpResponseException already carries the response to send.
        $exceptions->render(fn (Throwable $exception, Request $request) => $request->is('api/*') && ! $exception instanceof HttpResponseException
            ? ApiError::response('server_error', __('The server could not complete this request. Try again later.'), 500)
            : null);

        // Never render debug request bodies for guest credentials, even in a local environment.
        $exceptions->render(function (Throwable $exception, Request $request): ?Response {
            if (! ProtectSelfCheckInResponses::appliesTo($request) || $exception instanceof HttpResponseException) {
                return null;
            }

            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            if ($status === 404 && $request->isMethod('GET') && ! $request->expectsJson()) {
                return response()->view('self-check-in-unavailable', [], 404);
            }

            return $status >= 500 ? response()->json(
                ['message' => __('The server could not complete this request. Try again later.')],
                $status,
                $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [],
            ) : null;
        });

        Inertia::handleExceptionsUsing(function (ExceptionResponse $exception): ?Response {
            $request = $exception->request;
            $status = $exception->statusCode();

            if ($request->is('api/*') || $request->expectsJson() || ProtectSelfCheckInResponses::appliesTo($request)
                || ! in_array($status, [403, 404, 419, 500, 503], true)
                || ($status === 500 && app()->environment('local'))) {
                return null;
            }

            // A missing page would crash the error response itself.
            try {
                app('inertia.view-finder')->find('errors');
            } catch (InvalidArgumentException) {
                return null;
            }

            $appearance = $request->cookie('appearance');
            View::share('appearance', in_array($appearance, ['light', 'dark', 'system'], true) ? $appearance : 'system');
            View::share('palette', HandleAppearance::palette($request));
            Inertia::flushShared();

            $response = $exception->rootView('app')->render('errors', ['status' => $status])->toResponse($request);

            $headers = $exception->response->headers->all();
            unset($headers['content-type'], $headers['content-length']);
            $response->headers->add($headers);
            $response->setVary('X-Inertia', replace: false);

            return $response;
        });
    })->create();
