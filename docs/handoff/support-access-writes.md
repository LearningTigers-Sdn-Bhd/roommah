# Support access with writes (D-053)

## Done

- Support can change the property as a chosen staff member. Blocked: admin, partner and account pages, staff, roles, bank details, guest ID documents, webhooks, booking API, AI and e-invoice settings, OTA accounts, door lock connection, go-live.
- Owner switch for refunds and voids, on by default. Owners are notified of each one.
- No time limit. The banner reminds after 30 minutes. No notice at start.
- Hotels see "Roommah Support Team" for an admin, the company name for a partner. End returns to the property page.
- The Owner switch blocks partners only.

## Behavior changes

- Migration drops `support_access_sessions.expires_at` and adds `property_settings.allow_support_money_corrections`.
- Notification type `support_access_started` is replaced by `support_money_correction`.

## Verified

- Pest: SupportAccess, Notifications, Property, Onboarding, Reservations, Arch. PHPStan, Pint, types check.

## Open

- Records such as `created_by` still name the staff member support worked as.
- Refund and void controls stay visible when the Owner switch is off. The server refuses them.
- The money notice does not carry the amount or reference.
- Not checked in a browser.
