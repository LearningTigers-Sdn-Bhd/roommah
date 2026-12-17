# Admin property detail

## Built

The shared property header keeps a single scrollable row of navigation links and a Manage menu across property views. Each section has its own GET destination and loads its own data. The directory keeps its segmented status filter. It defaults to 25 rows and accepts 10, 25, 50 or 100 via `per_page`. Page changes reuse the filter options. One grouped query supplies status counts and the page total, and one query loads the visible rows with owner and partner names.

## Ported from estatell

None. Roommah Go supplied the property shell, section layout and feature interaction reference.

## Behavior changes

Feature switches save immediately and stay on Features. Channel visibility follows the saved state. Changes to the booking mode still require confirmation. Staff has name and access filters. Partner assignment opens from Manage. Chat and API separates token management from the assistant permissions in Features. The checklist displays current channel setup and sync status.

## Frontend contract

The existing admin property routes supply propertyNav. New authenticated admin GET paths under /admin/properties/{property} include staff, features, ota-checklist, chat-api, partner and status. The old tab queries redirect to the corresponding pages. Chat and API requires the existing admin two-factor check. Upcoming counts confirmed reservation units from the business date. Activity exposes eight recent event names and timestamps.

## Results

Property, DoorLocks, Channels, SelfCheckIn, Owners, Transportation, Meals, Facilities, Packages, BookingEngine, Onboarding, Commissions, AiAssistant and Staff tests passed. The feature redirect test verifies both channel states and the resulting navigation. Chromium verified the seven tab links at desktop and mobile widths. Browser writes were simulated for the switch check while real saves used the test database. No live tokens or settings changed.

## Chat API

Multiple named connections per property. The admin view shows token expiry and last use, ten recent revocations and a collapsible n8n guide using Roommah's message contract. Key status reflects saved configuration only. Token creation, replacement and revocation ran against the test database. Browser checks at desktop and 390 px used simulated writes. No live tokens changed. Property and AI tests passed (61 tests, 772 assertions). TypeScript, build, Pint and PHPStan passed. Composer audit still reports 34 advisories affecting seven packages.

## Independent Chat API connections

Apply 2026_12_17_000001_allow_multiple_ai_connections_per_property before deploying. Existing tokens are preserved. POST creates a separate connection. PUT rotates the selected ID in place and DELETE revokes only that ID. Both the assistant and API permission must be on to show the tab, create, rotate or send. Revocation by ID remains available to authorised admins even when the switches are off. The shared property spending limit still applies. Disabling the switches does not revoke credentials.

The property, AI and channels tests passed (119 tests, 1316 assertions). Type checks, build, Pint and PHPStan passed. Browser previews used mock connections. Composer audit continues to report 34 advisories in seven packages.

## Open

OTA lists now accepts optional owner submissions during onboarding review. Readiness lives in Channels. Admins mark accounts processed manually after checking Channex. Logins are optional, encrypted and excluded from page props. Revealing a login requires confirmed two-factor authentication and records an audit event. Apply the property_ota_accounts migration before deploying. Property, Channels and Onboarding suites passed (100 tests). Restricted accounts and pending properties still need visual checks.

## Staff filter refinement

Section headings have 20–24 px of space below the tab bar. OfficeTabs uses a shared animated selection for segmented filters, with reduced-motion support. Staff counts follow name search. Invitation actions appear only for properties without an active owner.

## Nested feature settings

Enabled features reveal booking mode cards, assistant permissions grouped by place and capability, and TTLock connection and automation status. The property manages TTLock automation. Mode changes require confirmation because they can unpublish the site or revoke tokens. Desktop and 390 px mobile checks used simulated enabled settings. Cancelling preserved the current mode. Property tests passed (29 tests, 468 assertions).

## Dorm beds and E-invoicing

The admin Features tab now controls BedRoomTypes and EInvoicing. Existing MyInvois settings grant access by default until an admin overrides it. Disabling access hides staff links and submission actions, blocks finance routes, and pauses both scheduled commands without clearing supplier settings. Kiosks and accounting sync are excluded. Property, Rooms and EInvoice suites passed (385 tests).

## Channels

The property Channels tab groups booking sites, rooms and rates, issues and bookings using the view query string. It uses the property in the admin route. Queued and running syncs refresh progress. Access and sync prerequisites appear before connection actions. Browser checks covered the demo and a simulated active connection, all views, refresh, Back and mobile width of 390 px. No external connection or sync was attempted.

Channels tests passed (55 tests, 472 assertions). Pint, PHPStan, TypeScript and build passed. Composer audit reported 34 advisories across seven Symfony packages. No dependencies changed.

The property tab is now OTA accounts. Channels opens Connections, alongside Rooms & rates, Issues and Bookings. Verified mobile width, refresh and Back after relabelling.

The Chat API setup guide now spans the full page below the connection and checklist. Desktop pairs request and response examples above fields and troubleshooting. Mobile stacks at 390 px. Verified 30 AI tests (216 assertions), build, types, PHPStan and Pint. The dependency audit findings remain unchanged.

Chat token creation and replacement require expiry (7, 30, 90, 180 days, year or never). Existing tokens keep their expiry. Verified blank selection, per-property isolation, all six lifetimes and simulated browser submissions. AI suite passed (31 tests, 234 assertions), build, types, PHPStan and Pint passed. Dependency audit findings unchanged.

## Property feature access and OpenAI settings

The property team uses Settings → General → AI assistant → View assistant settings. Saving a key and monthly limit works independently of optional permissions. Management is restricted to settings managers. AI settings, usage, staff inbox and guest AI routes check the property flag. Existing quote links recheck the parent features and relevant permissions. Walk-in and guest PIN routes require their own flags. OTA accounts remains available for onboarding as in Estatell. The separate Channels integration requires Channel manager.

Admin page assembly moved to Onboarding alongside the dashboard. Navigation and directory lookups use interfaces to keep module dependencies one-way. The route regression covers named module prefixes and complements functional checks. This is not an exhaustive audit of jobs or every permission combination.

Verified 1,097 tests across 16 modules (9,808 assertions), nine architecture tests, TypeScript, build, Pint and PHPStan. Local RH1101 screenshots were read-only. The n8n setup guide opens by default and can still be collapsed. The existing 34 Composer advisories on seven packages remain open.

## Creating properties

The directory form asks for property type and country, defaults to Malaysia and can activate Unit owners at creation. Choose the setup method before entering account details. The default invitation asks only for email. The recipient chooses their name and password through a 72-hour link. Switching methods keeps the email and clears the name and passwords. Set initial password requires the name, creates a new unverified owner and sends no invitation. At first sign-in the owner must enter an email code and replace the initial password. After 72 hours use Forgot password. Apply the initial_password_expiry migration before deploying. Non-Malaysian properties still start with MYR and Kuala Lumpur time.

## Demo staff and Manage actions

Demo City Hotel has one non-admin account per built-in role. Set DEMO_STAFF_PASSWORD locally before DemoSeeder or run `php artisan db:seed --class=DemoCityStaffSeeder` against the existing demo. Use owner, manager, front-desk, housekeeping or finance at @demo.roommah.test. Existing accounts retain their passwords.

The property menu opens dialogs for read-only staff support, partner assignment, suspension, reactivation and go-live. Partners use the same support form. Default to the first eligible owner and Support. Without an eligible owner, require an explicit staff selection. Show the property role, session duration and owner notice. The audit note field is always visible. Optional notes are limited to 200 characters and saved only on the support.started audit entry. The former pages have been removed. Reservation search opens the support dialog on the overview. Options load on demand and write routes still enforce permissions.

## Overview activity

The timeline groups the latest eight events by property-local date. Consecutive views within the same support session expand to show each page and timestamp. The overview shows actor and staff names, reason and duration. It excludes raw audit properties, notes and identifiers.

## Shared dialogs

Dialog and AlertDialog use the same modal styles. DialogHeader accepts an optional icon. Controlled dialogs remember the opener for keyboard focus. Keep custom layouts for search and sticky save bars.

## Property commissions

Booking Engine and Channel Manager each show the current platform rate, period status and next action. Dates include the last day. Start and stop dialogs use the shared calendar with a minimum date, quick choices and a live checkout summary. A follow-up period can be scheduled after the current one ends. The platform rate link applies across properties. Checked the three dialogs in Chromium with sample periods and ran the commission suite (30 tests, 274 assertions).
