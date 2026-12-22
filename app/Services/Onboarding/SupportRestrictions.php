<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** What a support session may not do. A new route that changes credentials, access or money belongs here. */
final class SupportRestrictions
{
    /** @var list<string> */
    private const array BLOCKED = [
        'guests.documents.*',
        'guests.document-search',
        'property.onboarding.go-live.*',
    ];

    /** Readable, never changed. @var list<string> */
    private const array BLOCKED_WRITES = [
        'property.settings.staff.*',
        'property.settings.roles.*',
        'property.onboarding.team.*',
        'property.onboarding.ota-accounts.*',
        'property.settings.door-locks.connect',
        'catalogues.bank-accounts.*',
        'settings.unit-owners.bank.update',
        'settings.booking-website.api.*',
        'settings.webhooks.*',
        'ai-assistant.settings.*',
        'finance.e-invoices.settings.*',
    ];

    /** @var list<string> */
    private const array MONEY = [
        'reservations.folios.payments.refunds.store',
        'reservations.folios.payments.void',
        'reservations.folios.refund-credit.store',
        'reservations.folios.online-refunds.retry',
        'reservations.folios.void',
        'events.folios.payments.refunds.store',
        'events.folios.payments.void',
        'events.folios.refund-credit.store',
        'events.folios.void-invoice-and-reopen',
        'finance.city-ledger.*.void',
        'finance.city-ledger.invoices.void-and-reopen',
        'finance.city-ledger.invoices.credit-notes.store',
        'finance.city-ledger.companies.payments.allocations.reverse',
        'finance.e-invoices.cancel',
        'finance.e-invoices.credit-notes.store',
        'finance.owner-statements.void',
        'finance.owner-statements.payments.store',
    ];

    /** Support stays inside the property's own pages. Admin, partner and account pages are closed. */
    public function isBlocked(Request $request): bool
    {
        $route = $request->route();
        if ($route === null || ! str_starts_with($route->uri(), 'p/{property')) {
            return true;
        }

        $name = (string) $route->getName();

        return Str::is(self::BLOCKED, $name) || (! $request->isMethodSafe() && Str::is(self::BLOCKED_WRITES, $name));
    }

    /** A refund, void or credit note, including a refund sent with a check-out or cancellation. */
    public function isMoneyCorrection(Request $request): bool
    {
        $name = (string) $request->route()?->getName();
        if ($request->isMethodSafe() || str_ends_with($name, 'preview') || str_ends_with($name, 'quote')) {
            return false;
        }

        return Str::is(self::MONEY, $name)
            || $request->filled('refund_amount')
            || collect((array) $request->input('rows'))->contains(static fn (mixed $row): bool => filled(data_get($row, 'refund_amount')));
    }
}
