<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SeoController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');
Route::get('robots.txt', [SeoController::class, 'robots']);
Route::get('sitemap.xml', [SeoController::class, 'sitemap']);

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/account.php';
require __DIR__.'/admin.php';
require __DIR__.'/admin-operations.php';
require __DIR__.'/guest.php';
require __DIR__.'/group.php';
require __DIR__.'/self-check-in.php';
require __DIR__.'/ai-assistant.php';
require __DIR__.'/owner.php';
require __DIR__.'/portal.php';
require __DIR__.'/partner.php';
require __DIR__.'/support-access.php';
require __DIR__.'/settings.php';
require __DIR__.'/staff/booking-website.php';
require __DIR__.'/staff/business-dates.php';
require __DIR__.'/staff/catalogues.php';
require __DIR__.'/staff/channels.php';
require __DIR__.'/staff/door-locks.php';
require __DIR__.'/staff/city-ledger.php';
require __DIR__.'/staff/city-ledger-invoices.php';
require __DIR__.'/staff/city-ledger-payments.php';
require __DIR__.'/staff/city-ledger-reports.php';
require __DIR__.'/staff/folio.php';
require __DIR__.'/staff/front-desk.php';
require __DIR__.'/staff/guest-requests.php';
require __DIR__.'/staff/housekeeping.php';
require __DIR__.'/staff/facilities.php';
require __DIR__.'/staff/events.php';
require __DIR__.'/staff/event-folio.php';
require __DIR__.'/staff/meals.php';
require __DIR__.'/staff/stay-view.php';
require __DIR__.'/staff/transportation.php';
require __DIR__.'/staff/guests.php';
require __DIR__.'/staff/night-audit.php';
require __DIR__.'/staff/onboarding.php';
require __DIR__.'/staff/owner-statements.php';
require __DIR__.'/staff/payouts.php';
require __DIR__.'/staff/e-invoices.php';
require __DIR__.'/staff/webhooks.php';
require __DIR__.'/staff/owners.php';
require __DIR__.'/staff/property-costs.php';
require __DIR__.'/staff/notifications.php';
require __DIR__.'/staff/property.php';
require __DIR__.'/staff/rates.php';
require __DIR__.'/staff/registration.php';
require __DIR__.'/staff/reports.php';
require __DIR__.'/staff/reservations.php';
require __DIR__.'/staff/rooms.php';
require __DIR__.'/staff/staff.php';
