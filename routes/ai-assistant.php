<?php

declare(strict_types=1);

use App\Enums\Staff\PermissionEnum;
use App\Features\AiAssistant;
use App\Http\Controllers\AiAssistant\AssistantSettingsController;
use App\Http\Controllers\AiAssistant\GuestChatController;
use App\Http\Controllers\AiAssistant\GuestQuoteController;
use App\Http\Controllers\AiAssistant\StaffChatController;
use App\Http\Middleware\EnsureSelfCheckInIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogoutDeactivatedUsers;
use App\Http\Middleware\RequirePropertyFeature;
use App\Http\Middleware\RequireStayAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('self-check-in/{property:code}')->name('ai-assistant.')
    ->withoutMiddleware([HandleInertiaRequests::class, LogoutDeactivatedUsers::class])
    ->middleware([EnsureSelfCheckInIsActive::class, RequirePropertyFeature::class.':'.AiAssistant::class])->controller(GuestChatController::class)
    ->group(function (): void {
        Route::get('ai/messages', 'show')->middleware('throttle:30,1')->name('lobby.show');
        Route::post('ai/messages', 'store')->middleware('throttle:10,1')->block(180, 1)->name('lobby.store');
        Route::post('ai/quotes', GuestQuoteController::class)->middleware('throttle:10,1')->name('lobby.quotes.store');
        Route::prefix('stay/ai')->name('stay.')->middleware(RequireStayAccess::class)->group(function (): void {
            Route::get('messages', 'show')->middleware('throttle:30,1')->name('show');
            Route::post('messages', 'store')->middleware('throttle:20,1')->block(180, 1)->name('store');
            Route::post('quotes', GuestQuoteController::class)->middleware('throttle:10,1')->name('quotes.store');
        });
    });

Route::prefix('p/{property:code}/ai-chats')->name('ai-assistant.inbox.')
    ->middleware(['auth', 'property.access', RequirePropertyFeature::class.':'.AiAssistant::class, 'can:'.PermissionEnum::FrontDeskView->value, 'cache.headers:private;no_store'])
    ->controller(StaffChatController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{thread}', 'show')->whereUuid('thread')->name('show');
        Route::post('{thread}/resolve', 'resolve')->whereUuid('thread')->name('resolve');
        Route::post('{thread}/close', 'close')->whereUuid('thread')->name('close');
    });

Route::prefix('p/{property:code}/settings/ai-assistant')->name('ai-assistant.settings.')
    ->middleware(['auth', 'property.access', RequirePropertyFeature::class.':'.AiAssistant::class, 'can:settings.manage', 'cache.headers:private;no_store'])
    ->controller(AssistantSettingsController::class)->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::get('usage', 'usage')->name('usage');
        Route::put('/', 'hotel')->name('update');
    });

Route::prefix('admin/properties/{property}/ai-assistant')->name('ai-assistant.admin.')
    ->middleware(['auth', 'can:admin', 'admin.2fa'])->controller(AssistantSettingsController::class)
    ->group(function (): void {
        Route::get('/', 'show')->middleware('cache.headers:private;no_store')->name('show');
        Route::put('/', 'admin')->name('settings');
        Route::post('connection', 'connection')->name('connection');
        Route::put('connections/{connectionId}', 'connection')->where('connectionId', '[1-9][0-9]{0,17}')->name('rotate');
        Route::delete('connections/{connectionId}', 'connection')->where('connectionId', '[1-9][0-9]{0,17}')->name('revoke');
    });
