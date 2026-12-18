# Front desk overview

## Built

The property dashboard opens on Today. To-do and Booked today each preview four rows. Booked today lists up to ten recent reservations and hides names without guest access. Free tonight includes sold counts by room type. Performance is available with report access. Admin and staff share the To-do panel and status ring. The property dashboard also uses HotelSkyline, OfficeTabs and StatStrip.

## Ported from Estatell

The overview follows Dashboard, Timeline view, Room view and Activity calendar. Roommah uses its existing pages, booking forms, permissions and business dates.

## Behavior changes

Desk overview has no separate menu entry or component. Its URL renders the property dashboard. The room board keeps same-day turns. The activity day view filters the weekly response.

## Frontend contract

The dashboard uses the existing tiles, todo and performance responses. Activity sessions look up reservation options by property and reference with reservations.view and facilities.book. Walk-ins use the existing check-in endpoint.

## Results

The build, TypeScript, lint, PHPStan, Pint and Composer audit passed. The dashboard test selection passed 16 tests with 359 assertions. Browser checks used test fixtures and demo data at desktop and phone widths.

## Open

No live booking, payment, check-in or move was submitted. Other overview screens await separate design review.
