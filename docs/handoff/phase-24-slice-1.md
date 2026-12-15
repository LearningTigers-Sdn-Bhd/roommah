# Phase 24 slice 1: Security review

## Built

- Checked the middleware patterns across 801 non-vendor routes. The route tests require authentication, property access and a gate on staff routes. Public web requests have a 180 per minute IP limit. Webhooks have a 300 per minute limit. Booking lookup uses the existing token limit.
- Moved invoice void authorization to a policy. Property dashboard, logo, status, onboarding and business date now require the property access gate. Onboarding retains its additional owner check.
- Checked numeric constraints against letters, exponents and 19- and 20-digit inputs. Covered the passkey binding as well as application routes.
- Reviewed request input, guest document upload handling, webhook signatures, logging and prop allowlists. The suite exercises property isolation and repeated writes. This was a route-group review, not an independent manual trace of every action behind all 801 routes.

## Ported from estatell

No source copied. Read the production environment guide at 352deaf75.

## Left out

Keyport routes do not exist. SEC-18 is deferred to phase 25.

## Fixed while porting

- SEC-01. Partner invitation links now match the 72-hour lifetime in the register. Staff invitation tests cover hashing and reuse. PartnerAccessTest checks the expiry boundary. Platform admins use a password reset link.
- SEC-03 and SEC-09. AuthUserDataTest verifies the exact allowlist. AdminTwoFactorTest checks the local exception.
- SEC-11, SEC-12, SEC-13 and SEC-15. SecurityTest covers strict Eloquent, the enforced morph map, CI audit command, protected session settings, headers and literal SQL wildcards.
- GuestIdentityDocumentTest selects the exact audit event instead of relying on database row order. AdminDashboardTest sends the current Inertia version when checking query counts.

## Behavior changes

New partner invites expire after 72 hours. Oversize IDs return 404. Invalid login fields reach validation and malformed dashboard tabs fall back to the default. Outside local, responses disallow framing, omit referrers and set HSTS and nosniff. Outside local and testing, protected sessions and debug-off are enforced. Strict Eloquent checks now apply in production.

## Frontend contract

No new endpoints, props or form fields. Existing public routes may return 429. The invoice void gate still depends on document type.

## Results

- Gitleaks 8.30.1 scanned 229 commits across local refs and a copy of the non-ignored working tree. Seven history findings and four current matches were a test password digest, two synthetic idempotency keys and a checklist identifier. No live credential identified. No blanket exclusions added.
- Pint passed after formatting. PHPStan reported zero errors. Composer audit found no security vulnerability advisories.
- Full parallel suite passed. 2,011 tests, 21,137 assertions.

## Open

An earlier run collided with a separate checkout's database resets. Another saw tests added while its workers had older middleware loaded. Final verification used dedicated PostgreSQL worker databases. No staging or live provider checks.
