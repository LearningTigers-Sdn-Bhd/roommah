# Roommah brand and PMS colours

## Built

Registered the six Horizon colours in `resources/css/horizon.css`. Use the existing semantic classes or the `horizon-ink`, `horizon-navy`, `horizon-sky`, `horizon-sand`, `horizon-paper` and `horizon-white` Tailwind colours. Keep white text on navy and navy text on sand. Reserve sky for graphics.

Registered the 15 named PMS palettes in `resources/js/lib/pms-palettes.ts`. Each has a stable ID, a display name and the source swatches in order. Vivid Nightfall, Deep Sea and Meadow use sRGB samples because the references repeated one hex label across different colours.

## Ported from estatell

None.

## Left out

The marketing and authentication redesigns and the booking microsite are separate tasks. The starter content and its illustration remain on the welcome page.

## Theme selector

Settings, Appearance has a Theme colour section with Default and the 15 palettes. The choice is saved on the device (local storage and a `palette` cookie, so the server sets `data-palette` on first paint) and applies to every signed-in role, admins included. `resources/css/palettes.css` gives each palette a light and a dark primary and derives the rest from it. Public Horizon pages ignore it. `resources/js/lib/palettes.test.mjs` checks 4.5:1 contrast for every primary.

## Fixed while porting

None.

## Behavior changes

The welcome background, navigation and shared authentication layout use Horizon. The public layout keeps a light colour scheme even when the saved appearance is dark. The PMS appearance preference stays intact.

## Frontend contract

Keep `data-brand="horizon"` on the outer element of `welcome` and the shared auth layout, including invitation pages. Root variables follow that marker so shared controls and portals use the same colours. No route, prop, permission or form changes.

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors
php artisan test --compact --parallel tests/Feature/Auth
Tests: 25 passed (71 assertions)
php artisan test --compact --parallel tests/Feature/Settings
Tests: 13 passed (78 assertions)
composer audit
No security vulnerability advisories found.
node --test resources/js/lib/*.test.mjs resources/js/features/*/*.test.mjs
tests 6 | pass 6 | fail 0
npm run check
Found no warnings or lint errors in 519 files
npm run types:check
tsc --noEmit (exit 0)
npm run build
Built in 4.65s
composer lint:check
PASS 3411 files
```

Chrome checked /, /login and /forgot-password using light at 1280px and dark and system-dark at 390px. All nine cases showed the paper background and navy primary action with white text, with no horizontal overflow. Removing the brand marker in the test restored the original light or dark colours without changing the saved preference.

## Open

The browser checks used a simulated layout change. Signed-in navigation, invitation links, other browsers and physical devices remain unverified. The theme choice is per device, not per account. Charts keep their default colours.
