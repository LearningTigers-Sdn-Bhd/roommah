# Roommah public site and account access

## Built

- Replaced the starter page with navigation, four property types, a front desk walkthrough, channel management, FAQs and account links.
- Captured the actual `front-desk/dashboard` page and staff layout with fictional Inertia data. The enlarged preview is a static image, not a live property.
- Redesigned account access, recovery, verification and invitations. The desktop layout pairs a room photograph with the form. Small screens show the form alone.
- Kept Horizon on both public surfaces. The PMS palettes, appearance settings and internal layouts are unchanged.

### Screenshots

| Page    | Desktop                                        | Mobile                                       |
| ------- | ---------------------------------------------- | -------------------------------------------- |
| Landing | [1440 px](public-experience/landing-1440.webp) | [375 px](public-experience/landing-375.webp) |
| Login   | [1440 px](public-experience/login-1440.webp)   | [375 px](public-experience/login-375.webp)   |

### Sources

Design research: 21st [split hero](https://21st.dev/@felipemenezes098/components/hero-08), [travel sign-in](https://21st.dev/@coderislive07/components/travel-connect-signin-1) and [minimal sign-in](https://21st.dev/@zochory/components/sign-in-minimalist). The arch, horizon mark and service bell are original. No reference code or packages were installed.

Photos: [resort](https://images.unsplash.com/photo-1566073771259-6a8506099945), [suite](https://images.unsplash.com/photo-1611892440504-42a792e24d32) and [garden](https://images.unsplash.com/photo-1520250497591-112f2f40a3f4). Local WebP copies under the [Unsplash License](https://unsplash.com/license). No third-party image requests.

Product sources: `pages/front-desk/dashboard.tsx`, `pages/reservations/folio.tsx`, `pages/housekeeping/index.tsx`, `pages/property/channels/index.tsx`, `FlushChannelAriTest`, `IngestChannelBookingTest` and `AuditReadinessTest`. Channel setup is administrator-managed through Channex. No direct OTA partnerships claimed.

## Ported from estatell

None.

## Left out

Guest booking, public registration, PMS theme selection, pricing and endorsements. No backend or dependency changes.

## Fixed while porting

Login uses natural keyboard order. Auth password visibility buttons are keyboard accessible. Login and recovery errors are announced. Two-factor inputs have accessible names. Invitation refusals share a next step and login link.

## Behavior changes

The home page now explains the product. Its account links still open Log in for guests and Dashboard for signed-in users. The mobile menu closes on Escape or section selection. The FAQ uses native disclosures. The public pages respect reduced motion.

## Frontend contract

`home` renders `welcome` with shared `auth.user`. Existing Wayfinder routes, Form submissions, password rules, passkey options, verification timers, token handling, processing states and redirects are unchanged. No new routes or props. Staff, partner, owner and company portal invitations continue to use the shared authentication layout, including unavailable states.

## Results

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G --no-progress
{"tool":"phpstan","result":"passed","errors":0}
php artisan test --compact --parallel tests/Feature/<path> (one path per run)
Auth                                25 passed, 71 assertions
Accounts/DeviceVerificationTest.php  9 passed, 87 assertions
Staff/StaffInvitationTest.php        4 passed, 53 assertions
Staff/FirstOwnerInvitationTest.php   3 passed, 25 assertions
Partner/PartnerAccessTest.php        9 passed, 86 assertions
Owners/OwnerInvitationTest.php      14 passed, 116 assertions
Portal/PortalAccessTest.php         12 passed, 80 assertions
Settings/SecurityTest.php            5 passed, 41 assertions
Release/SecurityTest.php            11 passed, 4697 assertions
composer audit
No security vulnerability advisories found.
node --test resources/js/lib/*.test.mjs resources/js/features/*/*.test.mjs
6 passed, 0 failed
npm run check
Found no warnings or lint errors in 527 files
npm run types:check
tsc --noEmit (exit 0)
npm run build
built in 3.73s
composer lint:check
{"tool":"pint","result":"passed"}
```

Chromium reviewed at 375, 768, 1024 and 1440 px on the existing local application. Landing, login, forgot password, reset password and unavailable staff invitation passed all 60 width and light/dark/system combinations. System used a dark OS preference. The root kept a light scheme, paper background and navy headings with no horizontal overflow. Sampled normal text on solid backgrounds measured at least 7.01:1 on landing, 7.49:1 on login and 5.64:1 on the staff refusal.

Checked keyboard menu dismissal, anchors, FAQ, enlarged preview, login navigation, password reveal, remember me, invalid credentials, empty recovery email and return to login. Reduced motion disabled transitions. Isolated browser fixtures rendered the signed-in Dashboard links and protected or token-dependent screens with sample props. Checked recovery-mode switching and portal decline confirmation without submitting an invitation.

## Open

The existing local database lacks `partner_invitations`, `unit_owner_users` and `company_users`. Partner, owner and portal invitation URLs returned HTTP 500 before rendering. No local schema changes made. The corresponding forms and refusals rendered in isolation, and their Laravel tests passed on the testing database. Recheck live links against a migrated environment. No physical passkey, real mailbox, authenticated browser session, other browser engine or physical device was used. Independent audit pending.
